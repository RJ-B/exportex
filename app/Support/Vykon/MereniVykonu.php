<?php

namespace App\Support\Vykon;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Měření výkonu webových požadavků (middleware MeritVykon, šablona 1.2.0).
 *
 * Na jeden požadavek: doba odpovědi, počet a čas dotazů, paměť. Do `vykon_tras`
 * se přičte jedním dotazem po odeslání odpovědi (terminate) – den × trasa,
 * doba do histogramu KOSE, ze kterého VykonAplikace spočítá p50 a p95.
 *
 * Dotazy: pomalý (nad `vykon.pomaly_dotaz_ms`) a opakovaný (stejné SQL
 * s jinými hodnotami víckrát než `vykon.opakovany_dotaz` = N+1) se zapíšou
 * do `vykon_dotazy` s místem v kódu (první soubor z app/). Jen SQL
 * s otazníky – hodnoty (jména, e-maily, částky) se nikdy neukládají.
 *
 * Stejně jako ErrorLogger NIKDY nevyhodí výjimku – měření nesmí shodit web.
 */
class MereniVykonu
{
    /** Horní meze košů histogramu v ms (k0–k11); poslední = cokoli delšího. */
    public const KOSE = [50, 100, 200, 300, 500, 750, 1000, 1500, 2000, 3000, 5000, PHP_INT_MAX];

    private bool $aktivni = false;

    private float $start = 0.0;

    private int $dotazy = 0;

    private float $dotazyMs = 0.0;

    /** @var array<string, array{sql: string, pocet: int, misto: ?string}> */
    private array $opakovani = [];

    /** @var array<string, array{sql: string, ms: int, misto: ?string}> */
    private array $pomale = [];

    public function zacni(Request $request): void
    {
        $this->aktivni = (bool) config('vykon.mereni') && ! $this->vynechat($request);
        $this->start = defined('LARAVEL_START') && ! app()->runningUnitTests() ? LARAVEL_START : microtime(true);
        $this->dotazy = 0;
        $this->dotazyMs = 0.0;
        $this->opakovani = [];
        $this->pomale = [];
    }

    /** Posluchač DB::listen (AppServiceProvider) – mimo měřený požadavek nic nedělá. */
    public function dotaz(QueryExecuted $dotaz): void
    {
        if (! $this->aktivni) {
            return;
        }

        try {
            $this->dotazy++;
            $this->dotazyMs += $dotaz->time;
            $sql = self::normalizuj($dotaz->sql);
            $klic = md5($sql);

            $this->opakovani[$klic] ??= ['sql' => $sql, 'pocet' => 0, 'misto' => null];
            $this->opakovani[$klic]['pocet']++;

            // Místo v kódu jen jednou za opakovaný dotaz (backtrace není zadarmo).
            if ($this->opakovani[$klic]['pocet'] === $this->prahOpakovani()) {
                $this->opakovani[$klic]['misto'] = self::misto();
            }

            if ($dotaz->time >= (int) config('vykon.pomaly_dotaz_ms', 500)) {
                $ms = (int) round($dotaz->time);

                if ($ms > ($this->pomale[$klic]['ms'] ?? -1)) {
                    $this->pomale[$klic] = ['sql' => $sql, 'ms' => $ms, 'misto' => self::misto()];
                }
            }
        } catch (Throwable) {
            // Měření je bonus.
        }
    }

    public function zapis(Request $request, Response $response): void
    {
        if (! $this->aktivni) {
            return;
        }

        $this->aktivni = false; // vlastní zápis už neměřit

        try {
            $trasa = self::trasa($request);

            if ($trasa === null) {
                return;
            }

            $ms = (int) round((microtime(true) - $this->start) * 1000);
            $opakovane = array_filter($this->opakovani, fn (array $d) => $d['pocet'] >= $this->prahOpakovani());

            $this->pricti($trasa, $ms, $response->getStatusCode() >= 500, $opakovane !== []);

            foreach ($opakovane as $d) {
                $this->dotazDoLogu('opakovany', $d['sql'], $d['misto'], $trasa, 0, $d['pocet']);
            }

            foreach ($this->pomale as $d) {
                $this->dotazDoLogu('pomaly', $d['sql'], $d['misto'], $trasa, $d['ms'], 0);
            }
        } catch (Throwable) {
            // Měření nesmí shodit odpověď ani zaplnit log chyb.
        }
    }

    private function pricti(string $trasa, int $ms, bool $chyba, bool $opakovane): void
    {
        $kos = self::kos($ms);
        $pamet = (int) round(memory_get_peak_usage(true) / 1048576);
        $dotazyMs = (int) round($this->dotazyMs);
        $max = self::funkceMax();
        $ted = now();

        DB::table('vykon_tras')->upsert(
            [[
                'den' => $ted->toDateString(),
                'trasa' => $trasa,
                'pocet' => 1,
                'soucet_ms' => $ms,
                'max_ms' => $ms,
                'k'.$kos => 1,
                'dotazy' => $this->dotazy,
                'dotazy_max' => $this->dotazy,
                'dotazy_ms' => $dotazyMs,
                'opakovane' => (int) $opakovane,
                'chyby' => (int) $chyba,
                'pamet_max_mb' => $pamet,
                'created_at' => $ted,
                'updated_at' => $ted,
            ]],
            ['den', 'trasa'],
            [
                'pocet' => DB::raw('pocet + 1'),
                'soucet_ms' => DB::raw('soucet_ms + '.$ms),
                'max_ms' => DB::raw("{$max}(max_ms, {$ms})"),
                'k'.$kos => DB::raw('k'.$kos.' + 1'),
                'dotazy' => DB::raw('dotazy + '.$this->dotazy),
                'dotazy_max' => DB::raw("{$max}(dotazy_max, {$this->dotazy})"),
                'dotazy_ms' => DB::raw('dotazy_ms + '.$dotazyMs),
                'opakovane' => DB::raw('opakovane + '.(int) $opakovane),
                'chyby' => DB::raw('chyby + '.(int) $chyba),
                'pamet_max_mb' => DB::raw("{$max}(pamet_max_mb, {$pamet})"),
                'updated_at' => $ted,
            ],
        );
    }

    private function dotazDoLogu(string $druh, string $sql, ?string $misto, string $trasa, int $ms, int $opakovani): void
    {
        $max = self::funkceMax();
        $ted = now();

        DB::table('vykon_dotazy')->upsert(
            [[
                'otisk' => hash('sha256', $druh.'|'.$sql.'|'.$misto),
                'druh' => $druh,
                'sql' => mb_substr($sql, 0, 4000),
                'misto' => $misto !== null ? mb_substr($misto, 0, 255) : null,
                'trasa' => $trasa,
                'pocet' => 1,
                'max_ms' => $ms,
                'max_opakovani' => $opakovani,
                'poprve' => $ted,
                'naposledy' => $ted,
                'created_at' => $ted,
                'updated_at' => $ted,
            ]],
            ['otisk'],
            [
                'pocet' => DB::raw('pocet + 1'),
                'max_ms' => DB::raw("{$max}(max_ms, {$ms})"),
                'max_opakovani' => DB::raw("{$max}(max_opakovani, {$opakovani})"),
                'trasa' => $trasa,
                'naposledy' => $ted,
                'updated_at' => $ted,
            ],
        );
    }

    private function prahOpakovani(): int
    {
        return max(2, (int) config('vykon.opakovany_dotaz', 10));
    }

    private function vynechat(Request $request): bool
    {
        return $request->is(...(array) config('vykon.vynechat', [])) || $request->isMethod('OPTIONS');
    }

    /**
     * Název trasy, jinak její URI (`zbozi/{slug}`), ne adresa – jinak by každý
     * produkt byl jiná trasa. Livewire akce podle komponenty. Bez trasy (404) null.
     */
    public static function trasa(Request $request): ?string
    {
        $route = $request->route();

        if ($route === null) {
            return null;
        }

        if ($request->is('livewire*/update')) {
            $komponenty = [];

            foreach ((array) $request->input('components', []) as $k) {
                $nazev = json_decode((string) ($k['snapshot'] ?? ''), true)['memo']['name'] ?? null;

                if (is_string($nazev)) {
                    $komponenty[] = $nazev;
                }
            }

            return mb_substr('livewire:'.(implode(',', array_unique($komponenty)) ?: '?'), 0, 191);
        }

        $nazev = $route->getName();

        return mb_substr($request->method().' '.($nazev && ! str_starts_with($nazev, 'generated::') ? $nazev : '/'.ltrim($route->uri(), '/')), 0, 191);
    }

    public static function kos(int $ms): int
    {
        foreach (self::KOSE as $i => $mez) {
            if ($ms <= $mez) {
                return $i;
            }
        }

        return count(self::KOSE) - 1;
    }

    /** SQL bez hodnot: čísla a řetězce v textu dotazu na ?, seznamy (?, ?, ?) na (?…). */
    public static function normalizuj(string $sql): string
    {
        $sql = preg_replace(["/'(?:[^'\\\\]|\\\\.)*'/", '/\b\d+\b/'], ['?', '?'], $sql) ?? $sql;
        $sql = preg_replace('/\(\s*\?(?:\s*,\s*\?)+\s*\)/', '(?…)', $sql) ?? $sql;

        return trim(preg_replace('/\s+/', ' ', $sql) ?? $sql);
    }

    /** První soubor aplikace v zásobníku (app/…, resources/…) jako „cesta:řádek“. */
    public static function misto(): ?string
    {
        $koren = base_path().'/';

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 80) as $ramec) {
            $soubor = $ramec['file'] ?? null;

            if ($soubor === null || ! str_starts_with($soubor, $koren) || str_contains($soubor, '/app/Support/Vykon/') || str_ends_with($soubor, '/app/Providers/AppServiceProvider.php')) {
                continue;
            }

            $relativni = substr($soubor, strlen($koren));

            if (str_starts_with($relativni, 'app/') || str_starts_with($relativni, 'resources/') || str_starts_with($relativni, 'routes/') || str_starts_with($relativni, 'tests/')) {
                return $relativni.':'.($ramec['line'] ?? 0);
            }

            // Zkompilovaná šablona Blade – původní soubor je v komentáři na konci.
            if (str_starts_with($relativni, 'storage/framework/views/')) {
                $obsah = @file_get_contents($soubor) ?: '';

                return preg_match('#/\*\*PATH (.+?) ENDPATH\*\*/#', $obsah, $m)
                    ? str_replace($koren, '', $m[1])
                    : $relativni;
            }
        }

        return null;
    }

    private static function funkceMax(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? 'MAX' : 'GREATEST';
    }
}
