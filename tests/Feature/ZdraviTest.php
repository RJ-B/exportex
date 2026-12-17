<?php

namespace Tests\Feature;

use App\Enums\StavWebu;
use App\Models\ErrorLog;
use App\Models\MailLog;
use App\Models\Nastaveni;
use App\Support\Zdravi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kontrola zdraví pro portál: /zdravi rozhoduje o vrácení nasazení,
 * simren:zdravi --json čte portál přes SSH.
 */
class ZdraviTest extends TestCase
{
    use RefreshDatabase;

    public function test_zdravy_web_vraci_200_bez_podrobnosti(): void
    {
        $this->get('/zdravi')->assertOk()->assertSeeText('ok')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_spadla_databaze_vraci_503(): void
    {
        config(['database.connections.rozbita' => ['driver' => 'sqlite', 'database' => '/neexistuje/nikde.sqlite']]);
        $puvodni = config('database.default');
        config(['database.default' => 'rozbita']);

        try {
            $this->get('/zdravi')->assertStatus(503)->assertSeeText('chyba')->assertDontSeeText('neexistuje');
        } finally {
            config(['database.default' => $puvodni]);
        }
    }

    public function test_dalsi_databaze_webu_se_hlida_taky(): void
    {
        // Sdílené účty v jiné databázi: bez nich se nikdo nepřihlásí – web nefunguje.
        config(['database.connections.identita' => ['driver' => 'sqlite', 'database' => '/neexistuje/identita.sqlite']]);
        config(['sablona.databaze' => ['identita']]);

        $this->get('/zdravi')->assertStatus(503);
        $this->assertFalse(Zdravi::tvrde()['databaze:identita']['ok']);

        config(['database.connections.identita' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('identita');
        $this->get('/zdravi')->assertOk();
    }

    public function test_diagnostika_pro_portal(): void
    {
        // Vlastní storage, ať se nepočítají chyby ze skutečného logu projektu.
        $storage = sys_get_temp_dir().'/zdravi-'.uniqid();
        mkdir($storage.'/logs', 0777, true);
        mkdir($storage.'/framework/cache', 0777, true);
        $this->app->useStoragePath($storage);

        $log = storage_path('logs/zdravi-test.log');
        file_put_contents($log, implode("\n", [
            '['.now()->subHours(3)->format('Y-m-d H:i:s').'] testing.ERROR: stará chyba',
            '['.now()->subMinutes(20)->format('Y-m-d H:i:s').'] testing.ERROR: SQLSTATE spadlo spojení',
            '['.now()->subMinutes(5)->format('Y-m-d H:i:s').'] testing.INFO: jen informace',
            '['.now()->subMinutes(2)->format('Y-m-d H:i:s').'] testing.CRITICAL: došla paměť',
            // 404 od botů (starší řádky z doby před filtrem) se do chyb nepočítají.
            '['.now()->subMinutes(1)->format('Y-m-d H:i:s').'] testing.ERROR: The route careers could not be found. {"exception":"[object] (Symfony\\\\Component\\\\HttpKernel\\\\Exception\\\\NotFoundHttpException(code: 0): The route careers could not be found. at /app/vendor/x.php:1)"}',
            '['.now()->subMinutes(1)->format('Y-m-d H:i:s').'] testing.ERROR: The GET method is not supported for route posta/webhook. {"exception":"[object] (Symfony\\\\Component\\\\HttpKernel\\\\Exception\\\\MethodNotAllowedHttpException(code: 0): x)"}',
        ])."\n");
        Zdravi::znackaPlanovace();

        try {
            $this->artisan('simren:zdravi', ['--json' => true])->assertSuccessful();
            $d = Zdravi::diagnostika();
        } finally {
            array_map('unlink', array_merge(glob($storage.'/*/*.*') ?: [], glob($storage.'/framework/cache/*') ?: []));
            @rmdir($storage.'/logs');
            @rmdir($storage.'/framework/cache');
            @rmdir($storage.'/framework');
            @rmdir($storage);
        }

        $this->assertTrue($d['ok']);
        $this->assertSame(1, $d['verze']);
        $this->assertSame(2, $d['chyby']['za_hodinu']);
        $this->assertSame('došla paměť', $d['chyby']['posledni']['zprava']);
        $this->assertLessThan(5, $d['planovac']['pred_s']);
        $this->assertSame(0, $d['fronta']['selhane']);
    }

    public function test_planovac_ma_znacku(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('zdravi-planovac');
    }

    public function test_404_neni_chyba_aplikace(): void
    {
        $storage = sys_get_temp_dir().'/zdravi-404-'.uniqid();
        mkdir($storage.'/logs', 0777, true);
        mkdir($storage.'/framework/cache', 0777, true);
        $this->app->useStoragePath($storage);
        config(['logging.channels.single.path' => storage_path('logs/laravel.log'), 'logging.default' => 'single']);

        try {
            $this->get('/careers')->assertNotFound();
            $this->post('/zdravi')->assertStatus(405);
            $chyby = Zdravi::diagnostika()['chyby']['za_hodinu'];
            $log = (string) @file_get_contents(storage_path('logs/laravel.log'));
        } finally {
            array_map('unlink', array_merge(glob($storage.'/*/*.*') ?: [], glob($storage.'/framework/cache/*') ?: []));
            @rmdir($storage.'/logs');
            @rmdir($storage.'/framework/cache');
            @rmdir($storage.'/framework');
            @rmdir($storage);
        }

        $this->assertSame(0, $chyby, 'boti na /careers nesmí v portálu otevřít „Chyby v aplikaci“');
        $this->assertStringNotContainsString('NotFoundHttpException', $log);
        $this->assertSame(0, ErrorLog::query()->count());
    }

    public function test_udrzba_pro_portal_artisan_i_stav_webu(): void
    {
        $storage = sys_get_temp_dir().'/zdravi-udrzba-'.uniqid();
        mkdir($storage.'/framework', 0777, true);
        $this->app->useStoragePath($storage);

        try {
            $bez = Zdravi::diagnostika()['udrzba'];

            file_put_contents($storage.'/framework/down', '{}');
            $cas = now()->subMinutes(90)->getTimestamp();
            touch($storage.'/framework/down', $cas);
            Nastaveni::nastav(StavWebu::KLIC, StavWebu::Udrzba->value);
            $s = Zdravi::diagnostika()['udrzba'];
        } finally {
            @unlink($storage.'/framework/down');
            @rmdir($storage.'/framework');
            @rmdir($storage);
        }

        $this->assertFalse($bez['artisan']['zapnuta']);
        $this->assertNull($bez['artisan']['od']);
        $this->assertSame(['stav' => 'online', 'nazev' => 'Online', 'zapnuta' => false, 'od' => null, 'text' => null, 'konec' => null], $bez['stav_webu']);

        $this->assertTrue($s['artisan']['zapnuta']);
        $this->assertSame($cas, Carbon::parse($s['artisan']['od'])->getTimestamp());
        $this->assertSame('udrzba', $s['stav_webu']['stav']);
        $this->assertTrue($s['stav_webu']['zapnuta']);
        $this->assertNotNull($s['stav_webu']['od']);
    }

    public function test_zdravi_odpovida_i_v_udrzbe(): void
    {
        // Nasazení během údržby (artisan down): portál čte /zdravi a 503 by novou
        // verzi vrátil, i když funguje.
        $this->app->maintenanceMode()->activate(['retry' => 60, 'status' => 503]);

        try {
            $this->get('/zdravi')->assertOk()->assertSeeText('ok');
            $this->get('/admin/login')->assertStatus(503);
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
    }

    public function test_bez_doplnku_platby_jen_zapnuto_false(): void
    {
        // Web platby nepoužívá – portál nic nehlásí.
        $this->assertSame(['verze' => 1, 'zapnuto' => false], Zdravi::diagnostika()['platby']);
    }

    public function test_selhane_maily_a_ulohy_za_24_h_bez_adres(): void
    {
        MailLog::create(['to_email' => 'stary@example.cz', 'status' => 'failed', 'error' => 'Timeout'])
            ->forceFill(['failed_at' => now()->subDays(3)])->save();
        MailLog::create(['to_email' => 'klient@example.cz', 'status' => 'failed', 'error' => '550 <klient@example.cz> mailbox unavailable'])
            ->forceFill(['failed_at' => now()->subHour()])->save();
        MailLog::create(['to_email' => 'ok@example.cz', 'status' => 'sent']);

        $d = Zdravi::diagnostika();

        $this->assertSame(1, $d['maily']['selhane_24h']);
        $this->assertSame('550 <…> mailbox unavailable', $d['maily']['chyba']);
        $this->assertStringNotContainsString('@', json_encode($d['maily']));
        $this->assertArrayHasKey('selhane_24h', $d['fronta']);
    }
}
