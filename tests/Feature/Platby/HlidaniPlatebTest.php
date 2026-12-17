<?php

namespace Tests\Feature\Platby;

use App\Models\ErrorLog;
use App\Platby\HlidaniPlateb;
use App\Platby\StavPlatby;
use Tests\TestCase;

/** Platby, které visí u brány a samy se neozvou → Chyby jako platby (portál hned). */
class HlidaniPlatebTest extends TestCase
{
    use SPlatbami;

    public function test_visici_platba_se_nahlasi_jednou_chybou(): void
    {
        $cerstva = $this->platby()->zaloz($this->pozadavek());
        $visi = $this->platby()->zaloz($this->pozadavek(['reference' => 'X']));
        $visi->forceFill(['stav' => StavPlatby::Ceka, 'externi_id' => 'TEST-1', 'created_at' => now()->subDays(3)])->save();

        $this->assertSame(1, app(HlidaniPlateb::class)->zkontroluj());
        app(HlidaniPlateb::class)->zkontroluj();

        $chyba = ErrorLog::query()->sole();
        $this->assertSame('platby', $chyba->kategorie);
        $this->assertSame('critical', $chyba->level);
        $this->assertSame(2, (int) $chyba->occurrences);
        $this->assertStringContainsString($visi->verejne_id, $chyba->message);
        $this->assertStringNotContainsString($cerstva->verejne_id, $chyba->message);
    }

    public function test_bez_visicich_plateb_nic(): void
    {
        $this->platby()->zaloz($this->pozadavek());

        $this->assertSame(0, app(HlidaniPlateb::class)->zkontroluj());
        $this->assertSame(0, ErrorLog::query()->count());
    }
}
