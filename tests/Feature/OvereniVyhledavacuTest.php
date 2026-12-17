<?php

namespace Tests\Feature;

use App\Enums\StavWebu;
use App\Models\Nastaveni;
use App\Providers\AppServiceProvider;
use App\Support\Vyhledavace\IndexNow;
use App\Support\Zdravi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Přihlášení webu do vyhledávačů (hodnoty zapisuje portál do .env): ověřovací
 * meta značky Google a Seznamu jen v produkci, soubor klíče IndexNow
 * a simren:indexnow, který posílá jen nové a změněné adresy ze sitemapy.
 */
class OvereniVyhledavacuTest extends TestCase
{
    use RefreshDatabase;

    private const GOOGLE = 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789-_xyz';

    private const SEZNAM = 'sEzNaMkOd123';

    private const KLIC = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';

    protected function setUp(): void
    {
        parent::setUp();

        @unlink(storage_path(IndexNow::STAV));
        config([
            'vyhledavace.google' => self::GOOGLE,
            'vyhledavace.seznam' => self::SEZNAM,
            'vyhledavace.indexnow.klic' => self::KLIC,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink(storage_path(IndexNow::STAV));

        parent::tearDown();
    }

    private function produkce(string $url = 'https://firma.cz'): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => $url]);
        URL::useOrigin($url);
        AppServiceProvider::https();
    }

    public function test_test_ani_lokal_overovaci_znacky_nevypisuje(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('google-site-verification', false)
            ->assertDontSee('seznam-wmt', false);
    }

    public function test_produkce_vypise_overovaci_znacky(): void
    {
        $this->produkce();

        $this->get('https://firma.cz/')->assertOk()
            ->assertSee('<meta name="google-site-verification" content="'.self::GOOGLE.'">', false)
            ->assertSee('<meta name="seznam-wmt" content="'.self::SEZNAM.'">', false);
    }

    public function test_overeni_jde_i_pri_pripravujeme(): void
    {
        $this->produkce();
        Nastaveni::nastav(StavWebu::KLIC, StavWebu::Pripravujeme->value);

        $this->get('https://firma.cz/')->assertOk()
            ->assertSee('<meta name="google-site-verification" content="'.self::GOOGLE.'">', false);
    }

    public function test_hodnota_jineho_tvaru_se_nevypise(): void
    {
        $this->produkce();
        config(['vyhledavace.google' => '"><script>alert(1)</script>', 'vyhledavace.seznam' => null]);

        $this->get('https://firma.cz/')->assertOk()
            ->assertDontSee('google-site-verification', false)
            ->assertDontSee('seznam-wmt', false);
    }

    public function test_soubor_klice_indexnow(): void
    {
        $this->get('/'.self::KLIC.'.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')->assertContent(self::KLIC);
        $this->get('/abcdefgh12345678.txt')->assertNotFound();

        config(['vyhledavace.indexnow.klic' => null]);
        $this->get('/'.self::KLIC.'.txt')->assertNotFound();
    }

    public function test_mimo_produkci_indexnow_nic_neposila(): void
    {
        Http::fake();

        $this->assertFalse(IndexNow::maPraci());
        $this->artisan('simren:indexnow')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_posle_celou_sitemapu_a_pak_jen_zmeny(): void
    {
        $this->produkce();
        Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);

        $this->assertTrue(IndexNow::maPraci());
        $this->artisan('simren:indexnow')->assertSuccessful();

        Http::assertSent(function (Request $r) {
            return $r->url() === 'https://api.indexnow.org/indexnow'
                && $r['host'] === 'firma.cz'
                && $r['key'] === self::KLIC
                && $r['keyLocation'] === 'https://firma.cz/'.self::KLIC.'.txt'
                && in_array('https://firma.cz', $r['urlList'], true)
                && in_array('https://firma.cz/ochrana-osobnich-udaju', $r['urlList'], true);
        });

        // Beze změny se nic neposílá.
        $this->assertFalse(IndexNow::maPraci());
        $this->assertSame([], IndexNow::zmenene());

        // Změna obsahu webu (lastmod úvodu) → jen změněné adresy.
        $this->travel(1)->minutes();
        Nastaveni::nastav('web.podtitulek', 'Nový podtitulek');
        $zmenene = IndexNow::zmenene();
        $this->assertContains('https://firma.cz', $zmenene);
        $this->assertNotContains('https://firma.cz/ochrana-osobnich-udaju', $zmenene);

        $this->assertNotNull(Zdravi::diagnostika()['vyhledavace']['naposledy']);
        $this->assertTrue(Zdravi::diagnostika()['vyhledavace']['klic']);
        $this->assertSame(['google-site-verification', 'seznam-wmt'], Zdravi::diagnostika()['vyhledavace']['overeni']);
    }

    public function test_odmitnuti_se_zapise_a_adresy_zustanou_k_odeslani(): void
    {
        $this->produkce();
        Http::fake(['api.indexnow.org/*' => Http::response('', 403)]);

        $this->artisan('simren:indexnow', ['--json' => true])
            ->expectsOutputToContain('"ok":false')
            ->assertFailed();

        $this->assertTrue(IndexNow::maPraci());
        $this->assertSame('HTTP 403', Zdravi::diagnostika()['vyhledavace']['chyba']);
        $this->assertStringNotContainsString(self::KLIC, json_encode(Zdravi::diagnostika()));
    }
}
