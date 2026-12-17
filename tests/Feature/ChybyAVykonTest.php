<?php

namespace Tests\Feature;

use App\Models\ErrorLog;
use App\Platby\ChybaBrany;
use App\Services\ErrorLogger;
use App\Support\ChybyAplikace;
use App\Support\Vykon\MereniVykonu;
use App\Support\Vykon\VykonAplikace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Šablona 1.2.0 pro portál Sim&Ren: otisk chyby bez čísla řádku, kategorie
 * platby a měření výkonu (p50/p95, N+1, pomalé dotazy).
 */
class ChybyAVykonTest extends TestCase
{
    use RefreshDatabase;

    private function nahlas(string $zprava, array $kontext = [], ?string $kategorie = null): ErrorLog
    {
        app(ErrorLogger::class)->capture(new RuntimeException($zprava), $kontext, $kategorie);

        return ErrorLog::query()->latest('updated_at')->latest('id')->first();
    }

    public function test_stejna_chyba_na_jinem_radku_je_jeden_otisk(): void
    {
        app(ErrorLogger::class)->report(new RuntimeException('Košík 12 nenalezen'));
        $prvni = ErrorLog::query()->sole();
        app(ErrorLogger::class)->report(new RuntimeException('Košík 13 nenalezen')); // jiný řádek i číslo
        $radek = __LINE__ - 1;
        $druha = ErrorLog::query()->sole();

        $this->assertSame($prvni->fingerprint, $druha->fingerprint);
        $this->assertSame(2, (int) $druha->occurrences);
        $this->assertSame($radek, (int) $druha->line, 'Řádek ukazuje poslední výskyt.');
    }

    public function test_platba_se_pozna_a_jde_portalu_jako_kriticka(): void
    {
        $sKontextem = $this->nahlas('E-mail zákazníkovi neodešel', ['platba' => 'abc']);
        $rucne = $this->nahlas('Doklad nevznikl', [], ErrorLogger::PLATBY);
        $obycejna = $this->nahlas('Obrázek nejde zmenšit');

        $this->assertSame('platby', $sKontextem->kategorie);
        $this->assertSame('critical', $sKontextem->level);
        $this->assertSame('platby', $rucne->kategorie);
        $this->assertNull($obycejna->kategorie);
        $this->assertSame('error', $obycejna->level);
        $this->assertStringNotContainsString('kategorie', $rucne->message, 'Kategorie se nelepí do hlášky.');

        $vypis = collect(ChybyAplikace::vypis()['chyby'])->keyBy('zprava');
        $this->assertSame(2, ChybyAplikace::vypis()['verze']);
        $this->assertSame('platby', $vypis['Doklad nevznikl']['kategorie']);
        $this->assertSame('critical', $vypis['Doklad nevznikl']['uroven']);
        $this->assertSame('error', $vypis['Obrázek nejde zmenšit']['uroven']);
    }

    public function test_chyba_brany_je_platba(): void
    {
        app(ErrorLogger::class)->report(new ChybaBrany('Comgate neodpověděl'));

        $this->assertSame('platby', ErrorLog::query()->first()->kategorie);
    }

    public function test_migrace_prepocita_stare_otisky_a_slouci_stejne_chyby(): void
    {
        $stara = fn (string $otisk, string $zprava, int $radek, int $pocet, ?string $vyreseno = null) => ErrorLog::query()->forceCreate([
            'fingerprint' => $otisk, 'level' => 'error', 'exception' => 'RuntimeException', 'message' => $zprava,
            'file' => base_path('app/Http/Kosik.php'), 'line' => $radek, 'occurrences' => $pocet,
            'first_seen_at' => now()->subDays($pocet), 'last_seen_at' => now()->subHours($pocet), 'resolved_at' => $vyreseno,
        ]);
        $a = $stara(str_repeat('a', 64), 'Košík 5 nenalezen | {"wire_calls":"pridat"}', 10, 3);
        $b = $stara(str_repeat('b', 64), 'Košík 7 nenalezen', 20, 2);
        $c = $stara(str_repeat('c', 64), 'Jiná chyba', 30, 1);

        (require database_path('migrations/2026_12_17_100000_chyby_kategorie_a_vykon.php'))->up();

        $a->refresh();
        $b->refresh();
        // Zůstává ta s posledním výskytem (b), druhá se do ní připočte.
        $this->assertSame(str_repeat('b', 64), $b->otisk_drive, 'Portál podle původního otisku převezme incident.');
        $this->assertSame(5, (int) $b->occurrences);
        $this->assertNull($b->resolved_at);
        $this->assertSame(str_repeat('a', 64), $a->fingerprint, 'Sloučená zůstane, jen vyřešená.');
        $this->assertNotNull($a->resolved_at);
        $this->assertSame(str_repeat('c', 64), $c->refresh()->otisk_drive);

        // Nový výskyt po nasazení padne do přepočítané chyby, ne do nové.
        $e = new RuntimeException('Košík 9 nenalezen');
        (new \ReflectionProperty(\Exception::class, 'file'))->setValue($e, base_path('app/Http/Kosik.php'));
        app(ErrorLogger::class)->report($e);
        $this->assertSame(6, (int) $b->refresh()->occurrences);
        $this->assertSame(3, ErrorLog::query()->count());
    }

    public function test_mereni_vykonu_tras_a_opakovanych_dotazu(): void
    {
        config(['vykon.mereni' => true]);
        Route::get('/test-vykon', function () {
            foreach (range(1, 12) as $i) {
                DB::table('users')->where('id', $i)->first();
            }

            return 'ok';
        })->name('test.vykon');

        $this->get('/test-vykon')->assertOk();
        $this->get('/test-vykon')->assertOk();
        $this->get('/zdravi');

        $radek = DB::table('vykon_tras')->first();
        $this->assertSame('GET test.vykon', $radek->trasa);
        $this->assertSame(2, (int) $radek->pocet);
        $this->assertSame(2, (int) $radek->opakovane);
        $this->assertGreaterThanOrEqual(12, (int) $radek->dotazy_max);
        $this->assertSame(1, DB::table('vykon_tras')->count(), '/zdravi se neměří.');

        $dotaz = DB::table('vykon_dotazy')->first();
        $this->assertSame('opakovany', $dotaz->druh);
        $this->assertSame('select * from users where id = ? limit ?', str_replace(['"', '`'], '', $dotaz->sql));
        $this->assertStringStartsWith('tests/Feature/ChybyAVykonTest.php:', (string) $dotaz->misto);
        $this->assertSame(12, (int) $dotaz->max_opakovani);
        $this->assertSame(2, (int) $dotaz->pocet);

        $vypis = VykonAplikace::vypis();
        $this->assertTrue($vypis['ok']);
        $this->assertSame(2, $vypis['celkem']['pocet']);
        $this->assertSame('GET test.vykon', $vypis['trasy'][0]['trasa']);
        $this->assertCount(1, $vypis['dny']);
        $this->artisan('simren:vykon', ['--json' => true])->assertSuccessful();
        $this->artisan('simren:vykon')->assertSuccessful();
    }

    public function test_pomaly_dotaz_s_mistem_a_bez_hodnot(): void
    {
        config(['vykon.mereni' => true, 'vykon.pomaly_dotaz_ms' => 0]);
        Route::get('/test-pomaly', fn () => DB::table('users')->where('email', 'jana@example.cz')->whereIn('id', [1, 2, 3])->count());

        $this->get('/test-pomaly')->assertOk();

        $dotaz = DB::table('vykon_dotazy')->where('druh', 'pomaly')->where('sql', 'like', '%count(*)%')->first();
        $this->assertNotNull($dotaz);
        $this->assertStringNotContainsString('jana', $dotaz->sql);
        $this->assertStringContainsString('in (?…)', $dotaz->sql);
        $this->assertSame('GET /test-pomaly', $dotaz->trasa);
    }

    public function test_percentil_z_histogramu(): void
    {
        $kose = array_fill(0, 12, 0);
        $kose[1] = 90;  // do 100 ms
        $kose[6] = 10;  // do 1 s

        $this->assertSame(100, VykonAplikace::percentil($kose, 100, 0.5, 900));
        $this->assertSame(900, VykonAplikace::percentil($kose, 100, 0.95, 900), 'Nad maximum se nejde.');
        $this->assertSame(0, MereniVykonu::kos(10));
        $this->assertSame(11, MereniVykonu::kos(60000));
    }

    public function test_vypnute_mereni_nic_nezapisuje(): void
    {
        config(['vykon.mereni' => false]);
        Route::get('/test-vypnuto', fn () => 'ok');

        $this->get('/test-vypnuto')->assertOk();

        $this->assertSame(0, DB::table('vykon_tras')->count());
    }
}
