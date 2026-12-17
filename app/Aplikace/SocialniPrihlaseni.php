<?php

namespace App\Aplikace;

/**
 * Ověří ID token od Googlu nebo Applu (přihlášení v mobilní aplikaci).
 *
 * E-mailu ani jménu z aplikace se nevěří – bere se jen to, co je v podepsaném
 * tokenu: podpis proti JWKS poskytovatele, vydavatel (iss) a příjemce (aud)
 * podle `services.google.client_ids` / `services.apple.client_ids`
 * (.env GOOGLE_CLIENT_IDS, APPLE_CLIENT_IDS – čárkou oddělené).
 *
 * - Google: aud = OAuth klient aplikace (iOS) nebo serverový „web" klient
 *   (Android s `serverClientId`) – do GOOGLE_CLIENT_IDS patří oba.
 * - Apple: aud = bundle ID aplikace (nativní přihlášení na iOS).
 *
 * Jméno Apple v tokenu neposílá (aplikace ho dostane jen při prvním přihlášení
 * a pošle zvlášť) – proto `jmeno`/`prijmeni` z požadavku, ale jen u Applu.
 */
class SocialniPrihlaseni
{
    public const GOOGLE_JWKS = 'https://www.googleapis.com/oauth2/v3/certs';

    public const GOOGLE_ISS = ['accounts.google.com', 'https://accounts.google.com'];

    public const APPLE_JWKS = 'https://appleid.apple.com/auth/keys';

    public const APPLE_ISS = ['https://appleid.apple.com'];

    public function __construct(private OvereniJwt $jwt) {}

    public static function nastaveno(string $poskytovatel): bool
    {
        return self::prijemci($poskytovatel) !== [];
    }

    /** @return list<string> */
    public static function prijemci(string $poskytovatel): array
    {
        $hodnota = config("services.{$poskytovatel}.client_ids");
        $seznam = is_array($hodnota) ? $hodnota : explode(',', (string) $hodnota);

        return array_values(array_filter(array_map('trim', $seznam)));
    }

    /** Ověřená identita, nebo null (neplatný, prošlý nebo cizí token). */
    public function over(string $poskytovatel, string $token, ?string $jmeno = null, ?string $prijmeni = null): ?SocialniIdentita
    {
        [$jwks, $iss] = match ($poskytovatel) {
            'google' => [self::GOOGLE_JWKS, self::GOOGLE_ISS],
            'apple' => [self::APPLE_JWKS, self::APPLE_ISS],
            default => [null, []],
        };

        if ($jwks === null || ! self::nastaveno($poskytovatel)) {
            return null;
        }

        $obsah = $this->jwt->obsah($token, $jwks);

        if ($obsah === null
            || ! in_array($obsah->iss ?? null, $iss, true)
            || ! array_intersect((array) ($obsah->aud ?? []), self::prijemci($poskytovatel))
            || blank($obsah->sub ?? null)) {
            return null;
        }

        $email = isset($obsah->email) ? mb_strtolower(trim((string) $obsah->email)) : null;
        $overen = filter_var($obsah->email_verified ?? false, FILTER_VALIDATE_BOOL);

        return $poskytovatel === 'google'
            ? new SocialniIdentita('google', (string) $obsah->sub, $email, $overen, $obsah->given_name ?? null, $obsah->family_name ?? null)
            : new SocialniIdentita('apple', (string) $obsah->sub, $email, $overen, self::text($jmeno), self::text($prijmeni));
    }

    private static function text(?string $hodnota): ?string
    {
        $hodnota = trim((string) $hodnota);

        return $hodnota === '' ? null : mb_substr($hodnota, 0, 60);
    }
}
