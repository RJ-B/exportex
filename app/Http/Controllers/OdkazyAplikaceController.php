<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\OdkazyAplikace;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Odkazy do mobilní aplikace (doplněk Mobilní aplikace; Android App Links, iOS Universal Links).
 *
 * Telefon si při instalaci aplikace stáhne z domény soubory v /.well-known/ a podle nich pozná,
 * že odkazy na cesty z `aplikace.odkazy.cesty` (/obnova-hesla/*) má otevřít aplikace, ne prohlížeč.
 * Soubory musí jít přímo (200, application/json, bez přesměrování, session a cookies, i v údržbě) –
 * trasy jsou proto mimo skupinu web (MobilServiceProvider). Bez nastavení platný JSON s prázdnými údaji.
 */
class OdkazyAplikaceController extends Controller
{
    public function assetlinks(): JsonResponse
    {
        return $this->json($this->odkazy()->assetlinks());
    }

    public function appleAppSiteAssociation(): JsonResponse
    {
        return $this->json($this->odkazy()->appleAppSiteAssociation());
    }

    /**
     * Odkaz na nové heslo otevřený bez aplikace (počítač, telefon bez ní): obnova hesla na webu
     * (stránka administrace, ověří token stejně). Neplatný odkaz končí na žádosti o nový.
     */
    public function obnovaHesla(Request $request, string $token): RedirectResponse
    {
        $panel = Filament::getPanel('admin');
        $user = User::query()->where('email', (string) $request->query('email'))->first();

        return redirect()->to($user
            ? $panel->getResetPasswordUrl($token, $user)
            : $panel->getRequestPasswordResetUrl());
    }

    private function odkazy(): OdkazyAplikace
    {
        return new OdkazyAplikace(
            team: config('aplikace.odkazy.apple_team'),
            bundle: config('aplikace.odkazy.apple_bundle'),
            balicek: config('aplikace.odkazy.package'),
            otisky: config('aplikace.odkazy.android_otisky'),
            cesty: (array) config('aplikace.odkazy.cesty', []),
            appId: config('aplikace.odkazy.ios_app_id'),
            // Správce hesel v iOS / Androidu nabídne uložené heslo z webu i v aplikaci.
            webcredentials: true,
        );
    }

    private function json(array $obsah): JsonResponse
    {
        // Bez Cache-Control no-store: Apple i Google si soubor stahují samy.
        return response()->json($obsah, 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }
}
