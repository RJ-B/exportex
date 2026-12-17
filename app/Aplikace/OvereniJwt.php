<?php

namespace App\Aplikace;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Ověření podpisu JWT proti veřejným klíčům vydavatele (JWKS): ID tokeny
 * Googlu a Applu, tokeny Firebase App Check. Klíče jsou hodinu v mezipaměti;
 * když podpis nesedí, zkusí se jednou čerstvé (vydavatel mezitím klíče
 * vyměnil). Vrací obsah tokenu, nebo null – co s neplatným tokenem, řeší volající.
 *
 * Podpis je jen polovina: volající MUSÍ zkontrolovat i vydavatele (iss)
 * a příjemce (aud), jinak by prošel token vydaný pro cizí aplikaci.
 */
class OvereniJwt
{
    public function obsah(string $token, string $jwksUrl): ?object
    {
        foreach ([false, true] as $znovu) {
            try {
                return JWT::decode($token, JWK::parseKeySet($this->klice($jwksUrl, $znovu), 'RS256'));
            } catch (Throwable) {
                // druhý pokus s čerstvými klíči, pak null
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function klice(string $jwksUrl, bool $znovu): array
    {
        $klic = 'jwks:'.sha1($jwksUrl);

        if ($znovu) {
            Cache::forget($klic);
        }

        return Cache::remember($klic, 3600, fn () => Http::acceptJson()->timeout(10)->get($jwksUrl)->throw()->json());
    }
}
