<?php

namespace App\Support\Vyhledavace;

use App\Support\MapaWebu;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * IndexNow (api.indexnow.org → Bing, Seznam, Yandex…): po nasazení nebo změně
 * obsahu pošle adresy ze sitemapy, které jsou nové nebo mají novější lastmod.
 *
 * Klíč zapisuje portál do .env (INDEXNOW_KEY) a soubor /<klíč>.txt ho vrací
 * (ověření, že web klíč vlastní). Co už odešlo, je v souboru STAV
 * (storage/app – nasazení ho nepřepíše): adresa → otisk lastmod. Plánovač
 * se ptá maPraci() a příkaz simren:indexnow pošle jen rozdíl. Jen produkce
 * s webem Online (MapaWebu::indexovat).
 */
final class IndexNow
{
    public const STAV = 'app/private/indexnow.json';

    /** Nejvíc adres v jednom požadavku (limit IndexNow je 10 000). */
    public const DAVKA = 10000;

    public static function klic(): ?string
    {
        $klic = trim((string) config('vyhledavace.indexnow.klic'));

        return preg_match('/^[A-Za-z0-9-]{8,128}$/', $klic) === 1 ? $klic : null;
    }

    public static function zapnuto(): bool
    {
        return self::klic() !== null && MapaWebu::indexovat();
    }

    /** Adresy k odeslání: nové nebo změněné od posledního odeslání. @return list<string> */
    public static function zmenene(): array
    {
        $odeslane = self::stav()['adresy'] ?? [];

        return collect(self::otisky())
            ->filter(fn (string $otisk, string $adresa) => ($odeslane[$adresa] ?? null) !== $otisk)
            ->keys()->values()->all();
    }

    /** Levná kontrola pro plánovač (jen sitemapa z aplikace, nic ven). */
    public static function maPraci(): bool
    {
        return rescue(fn () => self::zapnuto() && self::zmenene() !== [], false, false);
    }

    /**
     * Pošle změněné adresy (nebo všechny s $vse). Vrací počet odeslaných.
     *
     * @return array{odeslano: int, stav: ?int}
     */
    public static function odesli(bool $vse = false): array
    {
        // bez překladu (zpráva pro portál a konzoli)
        $klic = self::klic() ?? throw new RuntimeException('Chybí INDEXNOW_KEY – zapisuje ho portál při předání do produkce.');

        if (! MapaWebu::indexovat()) {
            // bez překladu (zpráva pro portál a konzoli)
            throw new RuntimeException('Web se neindexuje (není produkce nebo není Online).');
        }

        $otisky = self::otisky();
        $adresy = $vse ? array_keys($otisky) : self::zmenene();
        $stav = self::stav();

        if ($adresy === []) {
            return ['odeslano' => 0, 'stav' => null];
        }

        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $kod = null;

        foreach (array_chunk($adresy, self::DAVKA) as $davka) {
            $odpoved = Http::timeout(20)->acceptJson()->post((string) config('vyhledavace.indexnow.adresa'), [
                'host' => $host,
                'key' => $klic,
                'keyLocation' => url('/'.$klic.'.txt'),
                'urlList' => $davka,
            ]);
            $kod = $odpoved->status();

            // 200 přijato, 202 přijato (klíč se teprve ověřuje); ostatní = chyba (400, 403 klíč, 422 cizí host, 429).
            if (! in_array($kod, [200, 202], true)) {
                self::uloz([...$stav, 'chyba' => 'HTTP '.$kod, 'chyba_at' => now()->toIso8601String()]);

                // bez překladu (zpráva pro portál a konzoli)
                throw new RuntimeException('IndexNow odmítl adresy (HTTP '.$kod.').');
            }
        }

        self::uloz([
            'adresy' => $otisky,
            'naposledy' => now()->toIso8601String(),
            'odeslano' => count($adresy),
            'chyba' => null,
            'chyba_at' => null,
        ]);

        return ['odeslano' => count($adresy), 'stav' => $kod];
    }

    /** Pro portál (zdraví): klíč ano/ne, poslední odeslání a chyba. Nikdy klíč. */
    public static function proZdravi(): array
    {
        $stav = self::stav();

        return [
            'klic' => self::klic() !== null,
            'naposledy' => $stav['naposledy'] ?? null,
            'odeslano' => $stav['odeslano'] ?? null,
            'chyba' => $stav['chyba'] ?? null,
            'overeni' => array_keys(Overeni::znacky()),
        ];
    }

    /** @return array<string, string> adresa => otisk lastmod */
    private static function otisky(): array
    {
        return collect(MapaWebu::polozky())
            ->mapWithKeys(fn (array $p) => [$p['loc'] => (string) $p['lastmod']?->toIso8601String()])
            ->all();
    }

    private static function stav(): array
    {
        $soubor = storage_path(self::STAV);
        $data = is_file($soubor) ? json_decode((string) file_get_contents($soubor), true) : null;

        return is_array($data) ? $data : [];
    }

    private static function uloz(array $stav): void
    {
        $soubor = storage_path(self::STAV);

        if (! is_dir(dirname($soubor))) {
            mkdir(dirname($soubor), 0755, true);
        }

        file_put_contents($soubor, json_encode($stav, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
