<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Obsah\ObsahWebu;
use App\Models\Nastaveni;
use App\Support\SekceWebu;
use Illuminate\Support\Facades\Storage;
use Simren\Mcp\Modely\Fotka;
use Simren\Mcp\Modely\Navrh;
use Simren\Mcp\Modely\Zmena;
use Simren\Mcp\Navrhy;
use Simren\Mcp\Opravneni;
use Simren\Mcp\Tests\SMcp;
use Tests\TestCase;

/**
 * Obsah webu pro AI asistenta: druhy obsahu z config/mcp.php → obsah (čtení,
 * úpravy, nové nepublikované, překlad, fotky) a kritické akce jen návrhem
 * schváleným v administraci – publikace, smazání (vratně), sekce, fotky.
 */
class ObsahWebuTest extends TestCase
{
    use SMcp;

    private const VSE = ['cteni', 'obsah', 'fotky', Opravneni::KRITICKE];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        ZkusebniClanek::tabulka();
        $this->druhy(['novinky' => ZkusebniClanek::druh()]);
    }

    private function druhy(array $druhy): void
    {
        config(['mcp.obsah' => $druhy]);
        config(['mcp.nastroje' => ObsahWebu::sNastroji((array) config('mcp.nastroje'))]);
    }

    private function clanek(array $hodnoty = []): ZkusebniClanek
    {
        return ZkusebniClanek::create([...['nadpis' => 'Otevíráme novou pobočku', 'perex' => 'Od pondělí v Klatovech.', 'autor' => 'Jana', 'aktivni' => true], ...$hodnoty]);
    }

    private function schval(string $nastroj): string
    {
        return Navrhy::schval(Navrh::query()->where('nastroj', $nastroj)->latest('id')->firstOrFail(), $this->spravce());
    }

    private function fotka(string $popis = 'Prodejna zvenku'): Fotka
    {
        $obrazek = imagecreatetruecolor(1600, 900);
        imagefill($obrazek, 0, 0, imagecolorallocate($obrazek, 200, 120, 40));
        ob_start();
        imagewebp($obrazek);
        Storage::disk('public')->put('mcp/fotky/zkouska.webp', (string) ob_get_clean());

        return Fotka::create(['cesta' => 'mcp/fotky/zkouska.webp', 'popis' => $popis, 'sirka' => 1600, 'vyska' => 900]);
    }

    public function test_bez_druhu_obsahu_nastroje_obsahu_nejsou(): void
    {
        $this->druhy([]);
        [, $token] = $this->klic(self::VSE);
        $nazvy = collect($this->mcp($token, 'tools/list')->json('result.tools'))->pluck('name');

        $this->assertNotContains('seznam_obsahu', $nazvy);
        $this->assertNotContains('publikuj_obsah', $nazvy);
        $this->assertContains('sekce_webu', $nazvy);
        $this->assertContains('zobraz_sekci', $nazvy);
        $this->assertContains('obrazek_pro_sdileni', $nazvy);

        // Bez oprávnění kriticke kritické nástroje AI vůbec nevidí.
        [, $bezKritickych] = $this->klic(['cteni', 'obsah', 'fotky']);
        $this->assertNotContains('zobraz_sekci', collect($this->mcp($bezKritickych, 'tools/list')->json('result.tools'))->pluck('name'));
    }

    public function test_cteni_obsahu(): void
    {
        $clanek = $this->clanek(['meta_popis' => 'Nová pobočka pekárny.']);
        $this->clanek(['nadpis' => 'Letní menu', 'aktivni' => false]);
        [, $token] = $this->klic(self::VSE);

        $druhy = $this->text($this->nastroj($token, 'seznam_obsahu'));
        $this->assertStringContainsString('novinky: Novinky – 2, nepublikovaných 1', $druhy);

        $nepublikovane = $this->text($this->nastroj($token, 'seznam_obsahu', ['druh' => 'novinky', 'stav' => 'nepublikovano']));
        $this->assertStringContainsString('Letní menu', $nepublikovane);
        $this->assertStringNotContainsString('pobočku', $nepublikovane);
        $this->assertStringContainsString('Otevíráme', $this->text($this->nastroj($token, 'seznam_obsahu', ['druh' => 'novinky', 'hledat' => 'pobočku'])));

        $detail = $this->text($this->nastroj($token, 'detail_obsahu', ['druh' => 'novinky', 'id' => $clanek->id]));
        $this->assertStringContainsString('Od pondělí v Klatovech.', $detail);
        $this->assertStringContainsString('Nová pobočka pekárny.', $detail);
        $this->assertStringContainsString('[obsah] (nejvýš 20000 znaků HTML)', $detail);
        $this->assertStringContainsString(__('mcp_web.detail_obsahu.preklad', ['jazyk' => 'en']), $detail);

        $this->nastroj($token, 'detail_obsahu', ['druh' => 'clanky', 'id' => 1])->assertJsonPath('result.isError', true);
        $this->nastroj($token, 'detail_obsahu', ['druh' => 'novinky', 'id' => 999])->assertJsonPath('result.isError', true);
    }

    public function test_uprava_textu_seo_a_altu_s_cistym_html_a_vracenim(): void
    {
        $clanek = $this->clanek();
        [, $token] = $this->klic(self::VSE);

        $this->nastroj($token, 'uprav_obsah', [
            'druh' => 'novinky', 'id' => $clanek->id,
            'texty' => ['perex' => '<b>Nově</b> i v neděli.', 'obsah' => '<p onclick="x()">Ahoj <a href="javascript:alert(1)">tady</a> <a href="https://example.cz" target="_blank">web</a></p><script>alert(1)</script>'],
            'seo_titulek' => 'Nová pobočka', 'seo_popis' => 'Pekárna nově i v Klatovech.', 'alt' => 'Výloha pekárny',
        ])->assertJsonMissingPath('result.isError');

        $clanek->refresh();
        $this->assertSame('Nově i v neděli.', $clanek->perex);
        $this->assertSame('<p>Ahoj <a>tady</a> <a href="https://example.cz">web</a></p>alert(1)', $clanek->obsah);
        $this->assertSame(['Nová pobočka', 'Pekárna nově i v Klatovech.', 'Výloha pekárny'], [$clanek->meta_titulek, $clanek->meta_popis, $clanek->foto_alt]);

        // Pole mimo definici druhu (publikace, autor…) AI nezmění.
        $this->nastroj($token, 'uprav_obsah', ['druh' => 'novinky', 'id' => $clanek->id, 'texty' => ['autor' => 'AI']])->assertJsonPath('result.isError', true);
        $this->nastroj($token, 'uprav_obsah', ['druh' => 'novinky', 'id' => $clanek->id, 'texty' => ['nadpis' => str_repeat('x', 161)]])->assertJsonPath('result.isError', true);
        $this->nastroj($token, 'uprav_obsah', ['druh' => 'novinky', 'id' => $clanek->id, 'texty' => ['nadpis' => '<b></b>']])->assertJsonPath('result.isError', true);

        Zmena::query()->sole()->vrat($this->spravce());
        $this->assertSame('Od pondělí v Klatovech.', $clanek->refresh()->perex);
        $this->assertNull($clanek->foto_alt);
    }

    public function test_novy_obsah_je_nepublikovany_na_konci_se_slugem(): void
    {
        $this->clanek(['slug' => 'letni-menu', 'poradi' => 4]);
        [, $token] = $this->klic(self::VSE, jenNavrhy: true);

        $this->nastroj($token, 'zaloz_obsah', ['druh' => 'novinky', 'texty' => ['nadpis' => 'Letní menu', 'perex' => 'Zmrzlina.'], 'seo_popis' => 'Letní menu pekárny.']);
        $this->assertSame(1, ZkusebniClanek::query()->count());

        $this->schval('zaloz_obsah');
        $novy = ZkusebniClanek::query()->latest('id')->first();

        $this->assertFalse($novy->aktivni);
        $this->assertSame(['letni-menu-2', 5, 'Redakce', 'Letní menu pekárny.'], [$novy->slug, $novy->poradi, $novy->autor, $novy->meta_popis]);

        $this->nastroj($token, 'zaloz_obsah', ['druh' => 'novinky', 'texty' => ['perex' => 'Bez názvu']])->assertJsonPath('result.isError', true);

        // Druh bez publikace AI nezakládá (byl by hned na webu).
        $this->druhy(['novinky' => ZkusebniClanek::druh(['publikace' => null])]);
        $this->nastroj($token, 'zaloz_obsah', ['druh' => 'novinky', 'texty' => ['nadpis' => 'Hned na webu']])->assertJsonPath('result.isError', true);
    }

    public function test_preklad_do_jazyka_webu(): void
    {
        $clanek = $this->clanek();
        [, $token] = $this->klic(self::VSE);

        $this->nastroj($token, 'preloz_obsah', ['druh' => 'novinky', 'id' => $clanek->id, 'jazyk' => 'en', 'texty' => ['nadpis' => 'New branch', 'perex' => 'From Monday.']])->assertJsonMissingPath('result.isError');
        $this->assertSame(['New branch', 'From Monday.', 'Otevíráme novou pobočku'], [$clanek->refresh()->nadpis_en, $clanek->perex_en, $clanek->nadpis]);

        $this->nastroj($token, 'preloz_obsah', ['druh' => 'novinky', 'id' => $clanek->id, 'jazyk' => 'de', 'texty' => ['nadpis' => 'Neu']])->assertJsonPath('result.isError', true);
        $this->nastroj($token, 'preloz_obsah', ['druh' => 'novinky', 'id' => $clanek->id, 'jazyk' => 'en', 'texty' => ['obsah' => 'Body']])->assertJsonPath('result.isError', true);
    }

    public function test_fotka_k_obsahu_a_obrazek_pro_sdileni(): void
    {
        $clanek = $this->clanek();
        $fotka = $this->fotka();
        [, $token] = $this->klic(self::VSE);

        $this->nastroj($token, 'fotka_k_obsahu', ['druh' => 'novinky', 'id' => $clanek->id, 'fotka' => $fotka->id])->assertJsonMissingPath('result.isError');
        $clanek->refresh();
        $this->assertStringStartsWith('clanky/', $clanek->foto);
        $this->assertStringEndsWith('.webp', $clanek->foto);
        Storage::disk('public')->assertExists($clanek->foto);
        $this->assertSame('Prodejna zvenku', $clanek->foto_alt);

        $this->nastroj($token, 'obrazek_pro_sdileni', ['stranka' => 'uvod', 'fotka' => $fotka->id])->assertJsonMissingPath('result.isError');
        $cesta = json_decode((string) Nastaveni::hodnota('seo.stranky'), true)['uvod']['obrazek'];
        $this->assertStringEndsWith('.jpg', $cesta);
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesizefromstring(Storage::disk('public')->get($cesta)), 0, 3));

        $this->nastroj($token, 'obrazek_pro_sdileni', ['stranka' => 'vychozi', 'fotka' => $fotka->id])->assertJsonMissingPath('result.isError');
        $this->assertStringStartsWith('web/sdileni/', (string) Nastaveni::hodnota('seo.obrazek'));

        $this->nastroj($token, 'obrazek_pro_sdileni', ['stranka' => 'neexistuje', 'fotka' => $fotka->id])->assertJsonPath('result.isError', true);
    }

    public function test_publikace_je_kriticky_navrh_s_dopadem_a_jde_vratit(): void
    {
        $skryty = $this->clanek(['nadpis' => 'Letní menu', 'aktivni' => false]);
        $druhy = $this->clanek(['nadpis' => 'Vánoční cukroví', 'aktivni' => false]);
        // Klíč bez Jen návrhy – kritické jde stejně návrhem.
        [, $token] = $this->klic(self::VSE);

        $text = $this->text($this->nastroj($token, 'publikuj_obsah', ['druh' => 'novinky', 'ids' => [$skryty->id, $druhy->id], 'publikovat' => true]));
        $this->assertStringContainsString(__('mcp.server.navrh_kriticky'), $text);
        $this->assertFalse($skryty->refresh()->aktivni);

        $navrh = Navrh::query()->sole();
        $dialog = Navrhy::dialog($navrh);
        $this->assertStringContainsString('Letní menu', $dialog);
        $this->assertStringContainsString('Vánoční cukroví', $dialog);
        $this->assertStringContainsString(e(trans_choice('mcp.dopad.pocet', 2, ['pocet' => 2])), $dialog);

        $this->schval('publikuj_obsah');
        $this->assertTrue($skryty->refresh()->aktivni);
        $this->assertTrue($druhy->refresh()->aktivni);

        foreach (Zmena::query()->get() as $zmena) {
            $zmena->vrat($this->spravce());
        }

        $this->assertFalse($skryty->refresh()->aktivni);
        $this->nastroj($token, 'publikuj_obsah', ['druh' => 'novinky', 'ids' => [999], 'publikovat' => true])->assertJsonPath('result.isError', true);
    }

    public function test_publikace_datem(): void
    {
        $this->druhy(['novinky' => ZkusebniClanek::druh(['publikace' => ['sloupec' => 'publikovano_at', 'typ' => 'datum']])]);
        $clanek = $this->clanek();
        [, $token] = $this->klic(self::VSE);

        $this->nastroj($token, 'publikuj_obsah', ['druh' => 'novinky', 'ids' => [$clanek->id], 'publikovat' => true]);
        $this->schval('publikuj_obsah');
        $this->assertNotNull($clanek->refresh()->publikovano_at);
        $this->assertStringContainsString(__('mcp_web.obsah.publikovano'), $this->text($this->nastroj($token, 'detail_obsahu', ['druh' => 'novinky', 'id' => $clanek->id])));

        Zmena::query()->sole()->vrat($this->spravce());
        $this->assertNull($clanek->refresh()->publikovano_at);
    }

    public function test_smazani_hromadne_vratne_a_soubory_zustanou(): void
    {
        Storage::disk('public')->put('clanky/foto.webp', 'x');
        $prvni = $this->clanek(['foto' => 'clanky/foto.webp']);
        $druhy = $this->clanek(['nadpis' => 'Letní menu']);
        $zustane = $this->clanek(['nadpis' => 'Zůstane']);
        [, $token] = $this->klic(self::VSE);

        $this->nastroj($token, 'smaz_obsah', ['druh' => 'novinky', 'ids' => [$prvni->id, $druhy->id]]);
        $this->assertSame(3, ZkusebniClanek::query()->count());
        $this->assertStringContainsString(e(__('mcp.dopad.vratne')), Navrhy::dialog(Navrh::query()->sole()));

        $this->schval('smaz_obsah');
        $this->assertSame([$zustane->id], ZkusebniClanek::query()->pluck('id')->all());
        Storage::disk('public')->assertExists('clanky/foto.webp');

        foreach (Zmena::query()->get() as $zmena) {
            $zmena->vrat($this->spravce());
        }

        $this->assertSame(3, ZkusebniClanek::query()->count());
        $this->assertSame('clanky/foto.webp', $prvni->refresh()->foto);

        $this->druhy(['novinky' => ZkusebniClanek::druh(['mazat' => false])]);
        $this->nastroj($token, 'smaz_obsah', ['druh' => 'novinky', 'ids' => [$prvni->id]])->assertJsonPath('result.isError', true);
    }

    public function test_kriticky_navrh_nejde_schvalit_bez_spravce(): void
    {
        $clanek = $this->clanek();
        [, $token] = $this->klic(self::VSE);
        $this->nastroj($token, 'smaz_obsah', ['druh' => 'novinky', 'ids' => [$clanek->id]]);

        try {
            Navrhy::schval(Navrh::query()->sole(), $this->spravce('klient'));
            $this->fail('Klient nesmí schválit smazání.');
        } catch (\RuntimeException) {
            $this->assertNotNull($clanek->fresh());
        }
    }

    public function test_sekce_webu_zapnout_vypnout_navrhem(): void
    {
        [, $token] = $this->klic(self::VSE);

        $this->assertStringContainsString('formular', $this->text($this->nastroj($token, 'sekce_webu')));
        $this->assertTrue(SekceWebu::zapnuta('formular'));

        $this->nastroj($token, 'zobraz_sekci', ['sekce' => 'formular', 'zapnout' => false]);
        $this->assertTrue(SekceWebu::zapnuta('formular'));
        $this->assertStringContainsString(e(__('mcp_web.zobraz_sekci.nyni', ['stav' => __('mcp_web.sekce_webu.zapnuta')])), Navrhy::dialog(Navrh::query()->sole()));

        $this->schval('zobraz_sekci');
        $this->assertFalse(SekceWebu::zapnuta('formular'));

        Zmena::query()->sole()->vrat($this->spravce());
        $this->assertTrue(SekceWebu::zapnuta('formular'));

        $this->nastroj($token, 'zobraz_sekci', ['sekce' => 'neexistuje', 'zapnout' => false])->assertJsonPath('result.isError', true);
    }

    public function test_smazani_fotek_pro_ai_vratne(): void
    {
        $fotka = $this->fotka();
        [, $token] = $this->klic(self::VSE);

        $this->nastroj($token, 'smaz_fotky', ['fotky' => [$fotka->id]]);
        $this->assertNotNull($fotka->fresh());

        $this->schval('smaz_fotky');
        $this->assertNull($fotka->fresh());
        Storage::disk('public')->assertExists('mcp/fotky/zkouska.webp');

        Zmena::query()->sole()->vrat($this->spravce());
        $this->assertNotNull($fotka->fresh());
    }

    public function test_kontrola_seo_obsahu(): void
    {
        $this->clanek(['foto' => 'clanky/a.webp']);
        $this->clanek(['nadpis' => 'Skryté', 'aktivni' => false]);
        [, $token] = $this->klic(self::VSE);

        $text = $this->text($this->nastroj($token, 'kontrola_seo'));
        $this->assertStringContainsString(__('mcp_web.kontrola_seo.bez_popisu', ['zaznam' => 'Novinky #1 Otevíráme novou pobočku']), $text);
        $this->assertStringContainsString(__('mcp_web.kontrola_seo.bez_altu', ['zaznam' => 'Novinky #1 Otevíráme novou pobočku']), $text);
        $this->assertStringNotContainsString('Skryté', $text);
    }

    public function test_tajne_sloupce_v_druhu_obsahu_nejdou(): void
    {
        $this->druhy(['novinky' => ZkusebniClanek::druh(['pole' => ['nadpis' => 160, 'api_token' => 100]])]);
        [, $token] = $this->klic(self::VSE);

        $this->nastroj($token, 'seznam_obsahu')->assertJsonPath('result.isError', true);
    }
}
