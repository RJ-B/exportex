<?php

namespace App\Http\Controllers\Api;

use App\Aplikace\SocialniPrihlaseni;
use App\Aplikace\UzivatelApi;
use App\Bezpecnost\DruhyKrok;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Přihlášení do mobilní aplikace (doplněk Mobilní aplikace, docs/mobilni-api.md): e-mail a heslo,
 * nebo Google / Apple (ověřený e-mail existujícího účtu). Nový účet tu nevzniká – účty zakládá
 * správce, registraci si projekt přidá sám. Odpověď `{token, uzivatel}` jako simren-api-starter.
 *
 * Účet se zapnutým druhým krokem (DruhyKrok) dostane `druhy_krok` a výzvu; token vydá až POST
 * /prihlaseni/druhy-krok s kódem z Authenticatoru (nebo obnovovacím kódem). Passkey aplikace neumí –
 * účet jen s passkeyem se v aplikaci nepřihlásí (druhý krok se nesmí obejít).
 */
class PrihlaseniController extends Controller
{
    /** Jak dlouho platí výzva k druhému kroku. */
    private const VYZVA_MINUT = 5;

    public function prihlaseni(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'heslo' => ['required', 'string', 'max:500'],
            'zarizeni' => ['nullable', 'string', 'max:120'],
        ]);

        $user = User::query()->where('email', Str::lower(trim($data['email'])))->first();

        // Účet bez hesla (založený z CRM nebo správcem) se přihlásí, až si heslo nastaví.
        if (! $user || blank($user->password) || ! Hash::check($data['heslo'], (string) $user->password)) {
            throw ValidationException::withMessages(['email' => __('api.prihlaseni.nesouhlasi')]);
        }

        return $this->poOvereni($user, $data['zarizeni'] ?? null);
    }

    /**
     * Google nebo Apple: ID token ověří server (podpis JWKS, iss, aud – SocialniPrihlaseni) a účet se
     * najde podle OVĚŘENÉHO e-mailu. Druhý krok platí stejně jako po hesle.
     */
    public function socialni(Request $request, SocialniPrihlaseni $overeni): JsonResponse
    {
        $data = $request->validate([
            'poskytovatel' => ['required', 'in:google,apple'],
            'id_token' => ['required', 'string', 'max:8000'],
            'jmeno' => ['nullable', 'string', 'max:60'],
            'prijmeni' => ['nullable', 'string', 'max:60'],
            'zarizeni' => ['nullable', 'string', 'max:120'],
        ]);
        $nazev = $data['poskytovatel'] === 'google' ? 'Google' : 'Apple';

        if (! SocialniPrihlaseni::nastaveno($data['poskytovatel'])) {
            return response()->json(['message' => __('api.prihlaseni.socialni_nenastaveno', ['nazev' => $nazev]), 'udrzba' => false], 503);
        }

        $identita = $overeni->over($data['poskytovatel'], $data['id_token']);

        if ($identita === null) {
            return response()->json(['message' => __('api.prihlaseni.socialni_neovereno', ['nazev' => $nazev])], 401);
        }

        if ($identita->email === null || ! $identita->emailOveren) {
            throw ValidationException::withMessages(['email' => __('api.prihlaseni.socialni_bez_emailu', ['nazev' => $nazev])]);
        }

        $user = User::query()->where('email', $identita->email)->first();

        if (! $user) {
            throw ValidationException::withMessages(['email' => __('api.prihlaseni.socialni_bez_uctu', ['email' => $identita->email])]);
        }

        return $this->poOvereni($user, $data['zarizeni'] ?? null);
    }

    public function druhyKrok(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vyzva' => ['required', 'string', 'size:40'],
            'kod' => ['required', 'string', 'max:40'],
        ]);

        $vyzva = Cache::get($this->klicVyzvy($data['vyzva']));
        $user = is_array($vyzva) ? User::query()->find($vyzva['user']) : null;

        if ($user === null) {
            throw ValidationException::withMessages(['kod' => __('api.prihlaseni.vyzva_vyprsela')]);
        }

        $kod = (string) preg_replace('/\s+/', '', $data['kod']);
        $ok = rescue(function () use ($user, $kod) {
            $overeni = AppAuthentication::make()->recoverable();

            return ctype_digit($kod)
                ? $overeni->verifyCode($kod, $user->getAppAuthenticationSecret(), shouldPreventCodeReuse: true)
                : $overeni->verifyRecoveryCode($kod, $user);
        }, false);

        if (! $ok) {
            throw ValidationException::withMessages(['kod' => __('api.prihlaseni.kod_nesouhlasi')]);
        }

        Cache::forget($this->klicVyzvy($data['vyzva']));

        return $this->vydat($user, $vyzva['zarizeni'] ?? null);
    }

    public function odhlaseni(Request $request): Response
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    /** Účet prošel heslem nebo Googlem / Applem – dál druhý krok (DruhyKrok), nebo token. */
    private function poOvereni(User $user, ?string $zarizeni): JsonResponse
    {
        if (DruhyKrok::maAuthenticator($user)) {
            $vyzva = Str::random(40);
            Cache::put($this->klicVyzvy($vyzva), ['user' => $user->id, 'zarizeni' => $zarizeni], now()->addMinutes(self::VYZVA_MINUT));

            return response()->json(['druhy_krok' => true, 'vyzva' => $vyzva]);
        }

        if (DruhyKrok::maPasskey($user)) {
            throw ValidationException::withMessages(['email' => __('api.prihlaseni.jen_passkey')]);
        }

        return $this->vydat($user, $zarizeni);
    }

    private function vydat(User $user, ?string $zarizeni): JsonResponse
    {
        $token = $user->createToken(mb_substr($zarizeni ?: __('api.zarizeni'), 0, 120));

        // Aktivita zapíše účet jako aktéra.
        Auth::guard('web')->setUser($user);
        AuditLogger::record('aplikace.prihlaseni', $user, __('api.prihlaseni.audit', ['jmeno' => $user->getFilamentName()]));

        return response()->json(['token' => $token->plainTextToken, 'uzivatel' => UzivatelApi::z($user)]);
    }

    private function klicVyzvy(string $vyzva): string
    {
        return 'api-druhy-krok:'.hash('sha256', $vyzva);
    }
}
