<?php

namespace Tests\Feature\Aplikace;

use App\Support\Zdravi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Bez doplňku Mobilní aplikace žádné API, odkazy do aplikace ani tabulky (výchozí stav šablony). */
class BezDoplnkuMobilTest extends TestCase
{
    use RefreshDatabase;

    /** Doplněk se čte při startu aplikace (routy, migrace) – proto env před setUp(). */
    public function createApplication()
    {
        putenv('SABLONA_DOPLNEK_MOBIL=0');

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        putenv('SABLONA_DOPLNEK_MOBIL');
        parent::tearDown();
    }

    public function test_bez_doplnku_api_ani_odkazy_nejsou(): void
    {
        $this->assertFalse(config('sablona.doplnky.mobil'));
        $this->assertFalse(Route::has('api.prihlaseni'));
        $this->getJson('/api/v1/verze-aplikace?platforma=ios&verze=1.0.0')->assertNotFound();
        $this->postJson('/api/v1/prihlaseni', ['email' => 'jana@example.cz', 'heslo' => 'x'])->assertNotFound();
        $this->get('/.well-known/assetlinks.json')->assertNotFound();
        $this->get('/obnova-hesla/abc')->assertNotFound();
        $this->assertFalse(Schema::hasTable('zarizeni_aplikace'));
        $this->assertNull(Zdravi::diagnostika()['odkazy_aplikace']);
    }

    public function test_doplnek_je_v_popisu_sablony_a_v_configu_vypnuty(): void
    {
        $text = (string) file_get_contents(base_path('.simren/sablona.yml'));
        $this->assertMatchesRegularExpression('/^doplnky:\s*\[[^\]]*\bmobil\b[^\]]*\]\s*$/m', $text);
        $this->assertMatchesRegularExpression('/^\s+doplnek:\s*mobil\s*$/m', $text);

        // CRM ho zapíná změnou výchozí hodnoty (DoplnkyRepa::zapnoutVTextu) – podoba musí sedět.
        $this->assertStringContainsString("'mobil' => (bool) env('SABLONA_DOPLNEK_MOBIL', false),", (string) file_get_contents(config_path('sablona.php')));
    }
}
