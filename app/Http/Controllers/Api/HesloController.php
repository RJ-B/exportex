<?php

namespace App\Http\Controllers\Api;

use App\Aplikace\ObnovaHeslaAplikace;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PravidlaHesla;
use Illuminate\Validation\ValidationException;

/**
 * Zapomenuté heslo z aplikace: e-mailem přijde odkaz /obnova-hesla/{token}?email=…, který otevře
 * aplikaci (Universal Links / App Links) a ta pošle nové heslo na POST /obnova-hesla. Bez aplikace
 * odkaz vede na obnovu hesla na webu (OdkazyAplikaceController). Odpověď na žádost je vždy stejná –
 * podle ní nejde zjistit, jestli účet existuje.
 */
class HesloController extends Controller
{
    public function zapomenute(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        Password::broker()->sendResetLink(['email' => Str::lower(trim($data['email']))], function (User $user, string $token): void {
            $user->notify(new ObnovaHeslaAplikace($token));
        });

        return response()->json(['message' => __('api.heslo.odeslano')]);
    }

    public function obnova(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:200'],
            'heslo' => ['required', 'string', 'confirmed', PravidlaHesla::min(10)],
        ], [
            'heslo.confirmed' => __('api.heslo.neshoduji'),
            'heslo.min' => __('api.heslo.kratke'),
        ]);

        $stav = Password::broker()->reset(
            ['email' => $data['email'], 'token' => $data['token'], 'password' => $data['heslo']],
            function (User $user, string $heslo): void {
                $user->forceFill(['password' => $heslo, 'remember_token' => Str::random(60)])->save();
                // Kdo heslo zapomněl, mohl přijít i o telefon – odhlásit všude.
                $user->tokens()->delete();
                event(new PasswordReset($user));
            },
        );

        if ($stav !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => __('api.heslo.neplati')]);
        }

        return response()->json(['message' => __('api.heslo.zmeneno')]);
    }
}
