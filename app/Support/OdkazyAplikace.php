<?php

namespace App\Support;

/**
 * Obsah souborů pro odkazy do mobilní aplikace (iOS Universal Links, Android App Links):
 * `/.well-known/apple-app-site-association` a `/.well-known/assetlinks.json`.
 *
 * Skládá se čistě z nastavení (`config/aplikace.php`, `.env` APLIKACE_*), nic z požadavku.
 * Chybějící nastavení není chyba: soubor je platný a jen nic neslibuje (prázdné `details`,
 * prázdné pole) – telefon pak odkazy otevírá v prohlížeči. Stejná třída je v šabloně API
 * (simren-api-starter), v doplňku Mobilní aplikace webových šablon i na webu K&N Gym, ať se chovají shodně.
 */
class OdkazyAplikace
{
    /**
     * @param  string|array<int, string>|null  $otisky  SHA-256 otisky podpisových certifikátů (čárkou, nebo pole)
     * @param  array<int, string>  $cesty  cesty, které otevírá aplikace (`/aplikace/*`)
     */
    public function __construct(
        private readonly ?string $team,
        private readonly ?string $bundle,
        private readonly ?string $balicek,
        private readonly string|array|null $otisky,
        private readonly array $cesty = ['/aplikace/*'],
        private readonly ?string $appId = null,
        private readonly bool $webcredentials = false,
    ) {}

    /** appID pro iOS: `TEAM.BUNDLE` (nebo hotové `ios_app_id`), prázdné = nenastaveno. */
    public function appId(): string
    {
        $hotove = trim((string) $this->appId);
        if ($hotove !== '') {
            return $hotove;
        }

        $team = trim((string) $this->team);
        $bundle = trim((string) $this->bundle);

        return $team !== '' && $bundle !== '' ? $team.'.'.$bundle : '';
    }

    /** Otisky ve tvaru `AB:CD:…` (velká písmena, dvojtečky); bez dvojteček se přijmou taky, neplatné a duplicitní se zahodí. */
    public function otisky(): array
    {
        $polozky = is_array($this->otisky) ? $this->otisky : explode(',', (string) $this->otisky);

        $vysledek = [];
        foreach ($polozky as $polozka) {
            $otisk = self::normalizujOtisk((string) $polozka);
            if ($otisk !== null) {
                $vysledek[$otisk] = $otisk;
            }
        }

        return array_values($vysledek);
    }

    public static function normalizujOtisk(string $otisk): ?string
    {
        $hex = strtoupper(preg_replace('/[\s:]/', '', $otisk) ?? '');

        if (strlen($hex) !== 64 || ! ctype_xdigit($hex)) {
            return null;
        }

        return implode(':', str_split($hex, 2));
    }

    public function appleAppSiteAssociation(): array
    {
        $appId = $this->appId();
        $cesty = array_values(array_filter(array_map(fn ($c) => trim((string) $c), $this->cesty), fn ($c) => $c !== ''));

        $soubor = ['applinks' => ['apps' => [], 'details' => []]];

        if ($appId !== '' && $cesty !== []) {
            $soubor['applinks']['details'] = [
                // iOS 13+
                ['appIDs' => [$appId], 'components' => array_map(fn (string $c) => ['/' => $c], $cesty)],
                // starší iOS
                ['appID' => $appId, 'paths' => $cesty],
            ];
        }

        if ($appId !== '' && $this->webcredentials) {
            $soubor['webcredentials'] = ['apps' => [$appId]];
        }

        return $soubor;
    }

    public function assetlinks(): array
    {
        $balicek = trim((string) $this->balicek);
        $otisky = $this->otisky();

        if ($balicek === '' || $otisky === []) {
            return [];
        }

        $vztahy = ['delegate_permission/common.handle_all_urls'];
        if ($this->webcredentials) {
            $vztahy[] = 'delegate_permission/common.get_login_creds';
        }

        return [[
            'relation' => $vztahy,
            'target' => ['namespace' => 'android_app', 'package_name' => $balicek, 'sha256_cert_fingerprints' => $otisky],
        ]];
    }
}
