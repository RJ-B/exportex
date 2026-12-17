<?php

namespace App\Support\Vykon;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Výkon aplikace pro portál Sim&Ren (`simren:vykon --json`, souhrn ve /zdravi).
 *
 * Z denních souhrnů `vykon_tras` (MereniVykonu): po trasách počet požadavků,
 * průměr, p50 a p95 z histogramu, dotazy na požadavek a požadavky s N+1;
 * po dnech celkový trend. K tomu pomalé a opakované dotazy s místem v kódu.
 * Percentil je horní mez koše, ve kterém leží (u posledního koše maximum) –
 * na trend a „zhoršilo se to“ stačí, přesné číslo není cíl.
 */
class VykonAplikace
{
    public const VERZE = 1;

    /** @return array<string, mixed> */
    public static function vypis(int $dni = 7): array
    {
        $dni = max(1, min($dni, 90));

        if (! Schema::hasTable('vykon_tras')) {
            return ['verze' => self::VERZE, 'ok' => false, 'chyba' => __('obecne.chyby_aplikace.vykon_bez_migrace')];
        }

        $od = now()->subDays($dni - 1)->toDateString();
        $radky = DB::table('vykon_tras')->where('den', '>=', $od)->get();

        $trasy = $radky->groupBy('trasa')
            ->map(fn ($r, $trasa) => ['trasa' => $trasa, ...self::souhrn($r)])
            ->sortByDesc(fn (array $t) => $t['pocet'] * $t['prumer_ms'])
            ->values()
            ->take(100)
            ->all();

        $dny = $radky->groupBy(fn ($r) => substr((string) $r->den, 0, 10))
            ->map(fn ($r, $den) => ['den' => $den, ...self::souhrn($r)])
            ->sortKeys()
            ->values()
            ->all();

        return [
            'verze' => self::VERZE,
            'ok' => true,
            'prostredi' => app()->environment(),
            'cas' => now()->toIso8601String(),
            'dni' => $dni,
            'mereni' => (bool) config('vykon.mereni'),
            'prahy' => [
                'pomaly_dotaz_ms' => (int) config('vykon.pomaly_dotaz_ms'),
                'opakovany_dotaz' => (int) config('vykon.opakovany_dotaz'),
            ],
            'celkem' => self::souhrn($radky),
            'dny' => $dny,
            'trasy' => $trasy,
            'dotazy' => self::dotazy($od),
        ];
    }

    /**
     * Krátký souhrn za 24 h do diagnostiky /zdravi (portál ho čte s ostatním zdravím).
     *
     * @return array<string, mixed>|null
     */
    public static function proZdravi(): ?array
    {
        if (! Schema::hasTable('vykon_tras')) {
            return null;
        }

        $vypis = self::vypis(1);

        return [
            'celkem' => $vypis['celkem'],
            'nejpomalejsi' => collect($vypis['trasy'])->where('pocet', '>=', 5)->sortByDesc('p95_ms')->take(5)
                ->map(fn (array $t) => collect($t)->only(['trasa', 'pocet', 'p95_ms', 'dotazy_prumer', 'opakovane'])->all())->values()->all(),
            'pomale_dotazy' => collect($vypis['dotazy'])->where('druh', 'pomaly')->count(),
            'opakovane_dotazy' => collect($vypis['dotazy'])->where('druh', 'opakovany')->count(),
        ];
    }

    /**
     * @param  iterable<object>  $radky
     * @return array<string, int|float>
     */
    public static function souhrn(iterable $radky): array
    {
        $pocet = $soucet = $max = $dotazy = $dotazyMax = $opakovane = $chyby = $pamet = 0;
        $kose = array_fill(0, count(MereniVykonu::KOSE), 0);

        foreach ($radky as $r) {
            $pocet += (int) $r->pocet;
            $soucet += (int) $r->soucet_ms;
            $max = max($max, (int) $r->max_ms);
            $dotazy += (int) $r->dotazy;
            $dotazyMax = max($dotazyMax, (int) $r->dotazy_max);
            $opakovane += (int) $r->opakovane;
            $chyby += (int) $r->chyby;
            $pamet = max($pamet, (int) $r->pamet_max_mb);

            foreach ($kose as $i => $n) {
                $kose[$i] = $n + (int) ($r->{'k'.$i} ?? 0);
            }
        }

        return [
            'pocet' => $pocet,
            'prumer_ms' => $pocet ? (int) round($soucet / $pocet) : 0,
            'p50_ms' => self::percentil($kose, $pocet, 0.5, $max),
            'p95_ms' => self::percentil($kose, $pocet, 0.95, $max),
            'max_ms' => $max,
            'dotazy_prumer' => $pocet ? round($dotazy / $pocet, 1) : 0,
            'dotazy_max' => $dotazyMax,
            'opakovane' => $opakovane,
            'chyby' => $chyby,
            'pamet_max_mb' => $pamet,
        ];
    }

    /** @param  list<int>  $kose */
    public static function percentil(array $kose, int $pocet, float $p, int $max): int
    {
        if ($pocet === 0) {
            return 0;
        }

        $cil = (int) ceil($pocet * $p);
        $soucet = 0;

        foreach ($kose as $i => $n) {
            $soucet += $n;

            if ($soucet >= $cil) {
                return min(MereniVykonu::KOSE[$i], $max);
            }
        }

        return $max;
    }

    /** @return list<array<string, mixed>> */
    private static function dotazy(string $od): array
    {
        if (! Schema::hasTable('vykon_dotazy')) {
            return [];
        }

        return DB::table('vykon_dotazy')->where('naposledy', '>=', $od)
            ->orderByRaw("CASE WHEN druh = 'pomaly' THEN max_ms ELSE max_opakovani * 10 END DESC")
            ->limit(50)->get()
            ->map(fn ($d) => [
                'druh' => $d->druh,
                'sql' => $d->sql,
                'misto' => $d->misto,
                'trasa' => $d->trasa,
                'pocet' => (int) $d->pocet,
                'max_ms' => (int) $d->max_ms,
                'max_opakovani' => (int) $d->max_opakovani,
                'poprve' => $d->poprve ? Carbon::parse($d->poprve)->toIso8601String() : null,
                'naposledy' => $d->naposledy ? Carbon::parse($d->naposledy)->toIso8601String() : null,
            ])->values()->all();
    }
}
