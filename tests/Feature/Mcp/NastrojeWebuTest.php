<?php

namespace Tests\Feature\Mcp;

use App\Models\Nastaveni;
use Simren\Mcp\Modely\Navrh;
use Simren\Mcp\Navrhy;
use Simren\Mcp\Tests\SMcp;
use Tests\TestCase;

/** Nástroje webu (jen šablony s veřejným webem): texty, SEO stránek, kontrola SEO. */
class NastrojeWebuTest extends TestCase
{
    use SMcp;

    public function test_texty_webu_a_informace(): void
    {
        [, $token] = $this->klic();
        Nastaveni::nastav('web.tagline', 'Pečeme od roku 1990');

        $this->assertStringContainsString('Pečeme od roku 1990', $this->text($this->nastroj($token, 'informace_o_webu')));

        $this->nastroj($token, 'uprav_texty_webu', ['tagline' => 'Nový podtitulek', 'meta_popis' => 'Rodinná pekárna'])->assertJsonMissingPath('result.isError');
        $this->assertSame('Nový podtitulek', Nastaveni::hodnota('web.tagline'));
        $this->assertStringContainsString('Nový podtitulek', $this->text($this->nastroj($token, 'texty_webu')));

        $this->nastroj($token, 'uprav_texty_webu', ['tagline' => str_repeat('x', 200)])->assertJsonPath('result.isError', true);
    }

    public function test_seo_stranky_pres_navrh_a_kontrola(): void
    {
        // Exportex má výchozí titulek úvodu v config/nastaveni.php – test počítá s prázdným SEO stránek.
        config(['nastaveni.vychozi' => []]);
        [, $token] = $this->klic(jenNavrhy: true);

        $this->assertStringContainsString('uvod', $this->text($this->nastroj($token, 'kontrola_seo')));

        $this->nastroj($token, 'uprav_seo_stranky', ['stranka' => 'uvod', 'popis' => 'Rodinná pekárna v Klatovech.']);
        $this->assertNull(Nastaveni::hodnota('seo.stranky'));

        Navrhy::schval(Navrh::query()->sole(), $this->spravce());
        $this->assertSame('Rodinná pekárna v Klatovech.', json_decode(Nastaveni::hodnota('seo.stranky'), true)['uvod']['popis']);

        $this->nastroj($token, 'uprav_seo_stranky', ['stranka' => 'neexistuje', 'popis' => 'X'])->assertJsonPath('result.isError', true);
    }
}
