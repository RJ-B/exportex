<?php

namespace App\Support\Vyhledavace;

/**
 * Ověřovací meta značky vyhledávačů do <head> (seo.overeni – v hlavičce Seo
 * i na stránce Připravujeme / Údržba, ať jde web ověřit i před spuštěním).
 *
 * Jen v produkci: test se ve vyhledávačích ověřovat nemá. Hodnoty zapisuje
 * portál do .env (GOOGLE_SITE_VERIFICATION, SEZNAM_WMT); co nemá tvar kódu,
 * se nevypíše.
 */
final class Overeni
{
    public const ZNACKY = [
        'google-site-verification' => 'vyhledavace.google',
        'seznam-wmt' => 'vyhledavace.seznam',
    ];

    /** @return array<string, string> název meta značky => obsah */
    /**
     * Měřicí ID GA4 z portálu (.env GA4_MEASUREMENT_ID) – jen v produkci.
     * Náhrada, když v Obsahu webu není vlastní GA4 ID (NastaveniWebu::nastroje).
     */
    public static function ga4(): ?string
    {
        $id = strtoupper(trim((string) config('vyhledavace.ga4')));

        return ! app()->isProduction() || preg_match('/^G-[A-Z0-9]{4,20}$/', $id) !== 1 ? null : $id;
    }

    public static function znacky(): array
    {
        if (! app()->isProduction()) {
            return [];
        }

        return collect(self::ZNACKY)
            ->map(fn (string $klic) => trim((string) config($klic)))
            ->filter(fn (string $obsah) => preg_match('/^[A-Za-z0-9_-]{8,128}$/', $obsah) === 1)
            ->all();
    }
}
