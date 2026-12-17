<?php

namespace Tests\Feature;

use App\Support\NastaveniWebu;
use App\Support\Vyhledavace\Overeni;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Měřicí ID GA4 z portálu (.env GA4_MEASUREMENT_ID): jen v produkci
 * a jen když web nemá vlastní GA4 ID; gtag se spustí až po souhlasu s cookies (cookie lišta).
 */
class Ga4ZPortaluTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['vyhledavace.ga4' => 'G-PORTAL123']);
    }

    private function produkce(): void
    {
        $this->app['env'] = 'production';
    }

    public function test_mimo_produkci_se_ga4_z_portalu_nepouzije(): void
    {
        $this->assertNull(Overeni::ga4());
        $this->assertArrayNotHasKey('ga4', NastaveniWebu::nastroje()['analytics']);
    }

    public function test_v_produkci_meri_id_z_portalu_jen_bez_vlastniho(): void
    {
        $this->produkce();

        $this->assertSame('G-PORTAL123', NastaveniWebu::nastroje()['analytics']['ga4']);
        $this->assertTrue(NastaveniWebu::meri());

        NastaveniWebu::uloz(['ga4_id' => 'G-VLASTNI99']);
        $this->assertSame('G-VLASTNI99', NastaveniWebu::nastroje()['analytics']['ga4']);
    }

    public function test_vypnute_mereni_nebo_spatny_tvar_nic(): void
    {
        $this->produkce();

        config(['vyhledavace.ga4' => 'UA-12345-1']);
        $this->assertNull(Overeni::ga4());

        config(['vyhledavace.ga4' => 'G-PORTAL123']);
        NastaveniWebu::uloz(['cookie_lista' => false]);
        $this->assertSame([], NastaveniWebu::nastroje()['analytics']);
    }
}
