<?php

namespace App\Support;

use App\Enums\StavWebu;
use App\Models\MailLog;
use App\Models\Nastaveni;
use App\Platby\StavPlateb;
use App\Support\Posta\StavPosty;
use App\Support\Posta\TestovaciSchranka;
use App\Support\Vyhledavace\IndexNow;
use App\Support\Vykon\VykonAplikace;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Zdraví aplikace pro portál Sim&Ren.
 *
 * Tvrdé kontroly (databáze, cache, zápis do storage) rozhodují, jestli web
 * funguje: /zdravi podle nich vrací 200 nebo 503 a nasazení se při 503
 * vrátí na předchozí verzi. Měkké (plánovač, fronta, chyby v logu, disk)
 * web neshodí – portál je čte přes SSH příkazem `simren:zdravi --json`
 * a hlásí. Podrobnosti proto nikdy nejdou přes HTTP ven.
 *
 * Soubor je samostatný, aby šel do staršího projektu zkopírovat při
 * převodu: tahle třída, příkaz Console/Commands/Zdravi.php, trasa
 * v bootstrap/app.php a značka plánovače v routes/console.php.
 */
final class Zdravi
{
    public const VERZE = 1;

    /** Značka, kterou každou minutu zapisuje plánovač (vůči storage/). */
    public const ZNACKA_PLANOVACE = 'framework/cache/zdravi-planovac';

    /** Z logu se čte jen konec – kvůli chybám za hodinu stačí. */
    private const LOG_KONEC = 2 * 1024 * 1024;

    /** Řádek logu s HTTP výjimkou 4xx (Symfony i Laravel) – do chyb se nepočítá. */
    private const HTTP_4XX = '/\b(NotFound|MethodNotAllowed|AccessDenied|Unauthorized|BadRequest|TooManyRequests|Gone|NotAcceptable|Conflict|LengthRequired|PreconditionFailed|PreconditionRequired|UnsupportedMediaType|UnprocessableEntity|Locked)HttpException\b|\bModelNotFoundException\b|\bTokenMismatchException\b|\bHttpException\(code: 0\): (?:Page Expired|Forbidden)\b/';

    /** GET /zdravi – jen 200 nebo 503, bez podrobností. */
    public function odpoved(): Response
    {
        $ok = collect(self::tvrde())->every(fn (array $k) => $k['ok']);

        return response($ok ? 'ok' : 'chyba', $ok ? 200 : 503, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Volá plánovač každou minutu. */
    public static function znackaPlanovace(): void
    {
        @file_put_contents(storage_path(self::ZNACKA_PLANOVACE), (string) time());
    }

    /** @return array<string, array{ok: bool, zprava: string}> */
    public static function tvrde(): array
    {
        $dalsi = [];

        // Další databáze, na kterých web stojí (sablona.databaze) – třeba sdílené účty.
        foreach ((array) config('sablona.databaze', []) as $spojeni) {
            $dalsi['databaze:'.$spojeni] = self::zkus(function () use ($spojeni) {
                DB::connection($spojeni)->select('select 1');

                return __('obecne.zdravi.odpovida');
            });
        }

        return [
            'databaze' => self::zkus(function () {
                DB::select('select 1');

                return __('obecne.zdravi.odpovida');
            }),
            ...$dalsi,
            'cache' => self::zkus(function () {
                $klic = 'zdravi:'.Str::random(12);
                Cache::put($klic, 1, 30);
                $precteno = Cache::get($klic);
                Cache::forget($klic);

                if ($precteno !== 1) {
                    throw new \RuntimeException(__('obecne.zdravi.zapsana_hodnota_se_neprecetla'));
                }

                return __('obecne.zdravi.zapisuje_a_cte');
            }),
            'storage' => self::zkus(function () {
                if (@file_put_contents(storage_path('framework/cache/zdravi-zapis'), (string) time()) === false) {
                    throw new \RuntimeException('do storage/framework/cache nejde zapisovat');
                }

                return __('obecne.zdravi.zapisovatelny');
            }),
            // Produkce nesmí posílat z testovací schránky test@simren.cz (portál hlásí).
            ...(app()->isProduction() ? ['posta_test' => self::zkus(fn () => TestovaciSchranka::overProdukci())] : []),
        ];
    }

    /** Úplná diagnostika pro portál. */
    public static function diagnostika(): array
    {
        $tvrde = self::tvrde();

        return [
            'verze' => self::VERZE,
            'ok' => collect($tvrde)->every(fn (array $k) => $k['ok']),
            'tvrde' => $tvrde,
            'planovac' => self::planovac(),
            'fronta' => self::fronta(),
            // Selhané e-maily za 24 h (log odeslaných) – portál od 3 hlásí „Selhávají e-maily“.
            'maily' => self::maily(),
            'chyby' => self::chyby(),
            'disk' => self::disk(),
            // Výkon za 24 h (MereniVykonu): p50/p95, nejpomalější trasy, pomalé a opakované dotazy.
            // Portál z toho kreslí trend a hlásí jen trvalé zhoršení.
            'vykon' => rescue(fn () => VykonAplikace::proZdravi(), null, false),
            // Pošta (posta.simren.cz): ok=false = pošta neodchází (nepropojeno, Pošta
            // nedostupná, nedoručené nad prahem) – portál otevře incident „Neodchází pošta“.
            'posta' => rescue(fn () => StavPosty::proZdravi(), null, false),
            'prostredi' => app()->environment(),
            'ladeni' => (bool) config('app.debug'),
            // Údržba: `artisan down` i Stav webu v administraci. Portál ukáže štítek
            // „V údržbě od …“ a údržbu produkce delší než hodinu připomene.
            'udrzba' => self::udrzba(),
            // Platební brána (doplněk platby): brána, klíče jen ano/ne, režim, poslední
            // platba a chyba. Portál ukáže stav a u produkce upozorní na testovací
            // režim nebo chybějící klíče. Nikdy hodnoty klíčů (StavPlateb).
            'platby' => rescue(fn () => StavPlateb::proZdravi(), null, false),
            // Vyhledávače: ověřovací značky v hlavičce (jen názvy) a poslední odeslání IndexNow.
            // Portál to ukáže v záložce Vyhledávače. Nikdy klíč (IndexNow::proZdravi).
            'vyhledavace' => rescue(fn () => IndexNow::proZdravi(), null, false),
            // Doplněk Mobilní aplikace: odkazy do aplikace (/.well-known/) – portál podle toho
            // zapíše APLIKACE_* (Team ID, bundle, SHA-256) v kroku Odkazy do aplikace.
            'odkazy_aplikace' => config('sablona.doplnky.mobil') ? [
                'zapnuto' => true,
                'cesty' => array_values((array) config('aplikace.odkazy.cesty', [])),
                'ios' => filled(config('aplikace.odkazy.apple_team')) || filled(config('aplikace.odkazy.ios_app_id')),
                'android' => filled(config('aplikace.odkazy.android_otisky')),
            ] : null,
        ];
    }

    /**
     * Údržba dvojího druhu: `artisan down` (soubor storage/framework/down, web
     * vrací 503 všem) a Stav webu v administraci (Údržba / Připravujeme – vidí
     * ho jen nepřihlášení). Od kdy = čas souboru, u Stavu webu poslední změna
     * nastavení. Stav webu mění klient v administraci, portál ho jen ukazuje.
     *
     * @return array{artisan: array{zapnuta: bool, od: ?string}, stav_webu: ?array{stav: string, nazev: string, zapnuta: bool, od: ?string, text: ?string, konec: ?string}}
     */
    public static function udrzba(): array
    {
        $soubor = storage_path('framework/down');
        $artisan = is_file($soubor);
        $cas = $artisan ? @filemtime($soubor) : false;

        return [
            'artisan' => [
                'zapnuta' => $artisan,
                'od' => $cas ? CasAplikace::zVenku((int) $cas)?->toIso8601String() : null,
            ],
            'stav_webu' => rescue(function () {
                $stav = StavWebu::aktualni();
                $zmena = $stav === StavWebu::Online
                    ? null
                    : Nastaveni::query()->whereKey(StavWebu::KLIC)->value('updated_at');

                $plan = UdrzbaWebu::plan();

                return [
                    'stav' => $stav->value,
                    'nazev' => $stav->nazev(),
                    'zapnuta' => $stav !== StavWebu::Online,
                    'od' => CasAplikace::zVenku($zmena)?->toIso8601String(),
                    // Text a předpokládaný konec údržby z CRM (jen v Údržbě).
                    'text' => $plan['text'],
                    'konec' => $plan['konec']?->toIso8601String(),
                ];
            }, null, false),
        ];
    }

    /** @return array{naposledy: ?string, pred_s: ?int} */
    private static function planovac(): array
    {
        $soubor = storage_path(self::ZNACKA_PLANOVACE);
        $cas = is_file($soubor) ? (int) @file_get_contents($soubor) : 0;

        return [
            'naposledy' => $cas > 0 ? CasAplikace::zVenku($cas)?->toIso8601String() : null,
            'pred_s' => $cas > 0 ? max(0, time() - $cas) : null,
        ];
    }

    /**
     * Selhané e-maily za 24 h z logu odeslaných (MailLog) a poslední chyba –
     * bez e-mailových adres a obsahu zpráv. Null = nezjištěno.
     *
     * @return array{selhane_24h: int, posledni: ?string, chyba: ?string}|null
     */
    private static function maily(): ?array
    {
        try {
            $selhane = MailLog::query()->where('status', MailLog::STATUS_FAILED)->where('failed_at', '>=', now()->subDay());
            $posledni = (clone $selhane)->latest('failed_at')->first(['failed_at', 'error']);
            $chyba = $posledni?->error ? preg_replace('/[^\s<>@"\'(),;:]+@[^\s<>@"\'(),;:]+/', '…', (string) $posledni->error) : null;

            return [
                'selhane_24h' => $selhane->count(),
                'posledni' => CasAplikace::zVenku($posledni?->failed_at)?->toIso8601String(),
                'chyba' => $chyba !== null ? Str::limit($chyba, 200) : null,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Fronta a selhané úlohy – ze spojení, kde opravdu leží (v aplikaci
     * s databází na firmu to nebývá výchozí spojení).
     *
     * selhane = všechny ve failed_jobs, selhane_24h = jen za posledních 24 h
     * (podle toho portál hlásí upozornění – staré selhání ho nedrží otevřené).
     *
     * @return array{cekajici: ?int, nejstarsi_s: ?int, selhane: ?int, selhane_24h: ?int}
     */
    private static function fronta(): array
    {
        $vysledek = ['cekajici' => null, 'nejstarsi_s' => null, 'selhane' => null, 'selhane_24h' => null];
        $fronta = (array) config('queue.connections.'.config('queue.default'), []);

        try {
            if (($fronta['driver'] ?? null) === 'database') {
                $spojeni = $fronta['connection'] ?? null;
                $tabulka = $fronta['table'] ?? 'jobs';

                if (Schema::connection($spojeni)->hasTable($tabulka)) {
                    $nejstarsi = DB::connection($spojeni)->table($tabulka)->whereNull('reserved_at')->min('available_at');
                    $vysledek['cekajici'] = DB::connection($spojeni)->table($tabulka)->count();
                    $vysledek['nejstarsi_s'] = $nejstarsi ? max(0, time() - (int) $nejstarsi) : null;
                }
            }

            $selhane = config('queue.failed.database');
            $tabulka = config('queue.failed.table', 'failed_jobs');

            if (Schema::connection($selhane)->hasTable($tabulka)) {
                $vysledek['selhane'] = DB::connection($selhane)->table($tabulka)->count();
                $vysledek['selhane_24h'] = DB::connection($selhane)->table($tabulka)
                    ->where('failed_at', '>=', now()->subDay())->count();
            }
        } catch (Throwable) {
            // Diagnostika fronty nesmí shodit zbytek – null = nezjištěno.
        }

        return $vysledek;
    }

    /**
     * Chyby v logu za poslední hodinu (ERROR a horší).
     *
     * @return array{za_hodinu: int, posledni: ?array{cas: string, zprava: string}}
     */
    private static function chyby(): array
    {
        $od = now()->subHour();
        $pocet = 0;
        $posledni = null;

        foreach (glob(storage_path('logs/*.log')) ?: [] as $soubor) {
            if (@filemtime($soubor) < $od->getTimestamp()) {
                continue;
            }

            $h = @fopen($soubor, 'r');
            if (! $h) {
                continue;
            }

            $velikost = (int) @filesize($soubor);
            fseek($h, max(0, $velikost - self::LOG_KONEC));
            $text = (string) stream_get_contents($h);
            fclose($h);

            preg_match_all('/^\[(\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d)[^\]]*\] [\w-]+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $text, $shody, PREG_SET_ORDER);

            foreach ($shody as [, $cas, , $zprava]) {
                // 404, 405, 403… nejsou chyba aplikace, jen běžný provoz (boti
                // zkoušejí /careers, /wp-login.php). Starší řádky v logu z doby
                // před filtrem v bootstrap/app.php se tak nepočítají taky.
                if (preg_match(self::HTTP_4XX, $zprava)) {
                    continue;
                }

                $kdy = rescue(fn () => Carbon::parse($cas), null, false);

                if (! $kdy || $kdy->lt($od)) {
                    continue;
                }

                $pocet++;

                if (! $posledni || $kdy->gte(Carbon::parse($posledni['cas']))) {
                    $posledni = ['cas' => $kdy->toIso8601String(), 'zprava' => Str::limit(trim($zprava), 300)];
                }
            }
        }

        return ['za_hodinu' => $pocet, 'posledni' => $posledni];
    }

    /** @return array{volne_procent: ?int} */
    private static function disk(): array
    {
        $volne = @disk_free_space(storage_path());
        $celkem = @disk_total_space(storage_path());

        return ['volne_procent' => $volne && $celkem ? (int) floor($volne / $celkem * 100) : null];
    }

    /** @return array{ok: bool, zprava: string} */
    private static function zkus(callable $kontrola): array
    {
        try {
            return ['ok' => true, 'zprava' => $kontrola()];
        } catch (Throwable $e) {
            return ['ok' => false, 'zprava' => Str::limit($e->getMessage(), 200)];
        }
    }
}
