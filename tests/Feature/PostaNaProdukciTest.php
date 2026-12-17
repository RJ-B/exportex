<?php

namespace Tests\Feature;

use App\Models\MailLog;
use App\Models\Nastaveni;
use App\Support\Posta\Odchozi;
use App\Support\Posta\PojistkaProdukce;
use App\Support\Posta\StavPosty;
use App\Support\Zdravi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/**
 * Na produkci nikdy mailer log / array: e-mail by se tvářil jako odeslaný
 * a nikomu by nedošel. Pojistka (PojistkaProdukce, z Propojeni::pouzij při
 * vytvoření správce pošty) přepne výchozí mailer na `posta` – propojená
 * aplikace pošle přes Poštu, nepropojená skončí chybou. simren:zdravi (blok
 * posta) to hlásí portálu jako problém. Lokálně a v testech beze změny.
 */
class PostaNaProdukciTest extends TestCase
{
    use RefreshDatabase;

    private const POSTA = 'https://posta.test';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function naProdukci(callable $co): mixed
    {
        $this->app['env'] = 'production';

        try {
            return $co();
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    /** Správce pošty znovu – jako první e-mail v novém požadavku (AppServiceProvider → Propojeni::pouzij). */
    private function novySpravcePosty(): void
    {
        $this->app->forgetInstance('mail.manager');
        $this->app->forgetInstance('mailer');
        Mail::clearResolvedInstances();
        app('mail.manager');
    }

    private function propoj(): void
    {
        Nastaveni::nastav('posta.url', self::POSTA);
        Nastaveni::nastav('posta.token', Crypt::encryptString('pst_testovaci'));
        Nastaveni::nastav('posta.webhook_tajemstvi', Crypt::encryptString('tajemstvi-webhooku-1'));
        Nastaveni::nastav('posta.adresy', json_encode([['adresa' => 'info@pekarna-novak.cz', 'jmeno' => 'Pekárna Novák']]));
    }

    public function test_produkce_s_mailerem_log_prepne_na_postu(): void
    {
        config(['mail.default' => 'log']);

        $this->naProdukci(fn () => $this->novySpravcePosty());

        $this->assertSame('posta', config('mail.default'));
        $this->assertSame(['transport' => 'posta'], config('mail.mailers.posta'));
        $this->assertSame('log', PojistkaProdukce::zEnv());
    }

    public function test_pojistka_chyti_array_i_vlastni_mailer_s_transportem_log(): void
    {
        config(['mail.default' => 'array']);
        $this->naProdukci(fn () => $this->novySpravcePosty());
        $this->assertSame('posta', config('mail.default'));

        config(['mail.mailers.zaloha' => ['transport' => 'log'], 'mail.default' => 'zaloha']);
        $this->naProdukci(fn () => $this->novySpravcePosty());
        $this->assertSame('posta', config('mail.default'));
    }

    public function test_lokalne_a_v_testech_zustava_log_i_smtp_beze_zmeny(): void
    {
        config(['mail.default' => 'log']);
        $this->novySpravcePosty();
        $this->assertSame('log', config('mail.default'));

        $this->app['env'] = 'local';
        try {
            $this->novySpravcePosty();
            $this->assertSame('log', config('mail.default'));
        } finally {
            $this->app['env'] = 'testing';
        }

        // Produkce s opravdovým mailerem (smtp) – pojistka nezasahuje.
        config(['mail.default' => 'smtp']);
        $this->naProdukci(fn () => $this->novySpravcePosty());
        $this->assertSame('smtp', config('mail.default'));
    }

    public function test_nepropojena_produkce_s_logem_skonci_chybou_ne_odeslano(): void
    {
        config(['mail.default' => 'log']);

        $chyba = $this->naProdukci(function () {
            $this->novySpravcePosty();

            try {
                Mail::raw('Potvrzení objednávky', fn ($m) => $m->to('jana@pekarna.cz')->subject('Objednávka'));
            } catch (TransportException $e) {
                return $e;
            }

            return null;
        });

        $this->assertInstanceOf(TransportException::class, $chyba);
        $this->assertStringContainsString('není propojená s Poštou', $chyba->getMessage());

        $log = MailLog::query()->sole();
        $this->assertSame(MailLog::STATUS_FAILED, $log->status);
        $this->assertSame(0, Odchozi::query()->count(), 'nečeká ve frontě na propojení, o kterém nikdo neví');
        Http::assertNothingSent();
    }

    public function test_propojena_produkce_s_logem_posle_pres_postu(): void
    {
        config(['mail.default' => 'log']);
        $this->propoj();
        Http::fake([self::POSTA.'/api/v1/zpravy' => Http::response(['id' => '01K6POSTA0000000000000000A', 'stav' => 've_fronte'], 202)]);

        $this->naProdukci(function () {
            $this->novySpravcePosty();
            Mail::raw('Potvrzení objednávky', fn ($m) => $m->to('jana@pekarna.cz')->subject('Objednávka'));
        });

        Http::assertSent(fn (Request $r) => $r->url() === self::POSTA.'/api/v1/zpravy' && $r['predmet'] === 'Objednávka');
        $this->assertSame('posta', config('mail.default'));

        // Propojená aplikace pošle – zdraví nehlásí problém.
        $stav = $this->naProdukci(fn () => StavPosty::proZdravi());
        $this->assertTrue($stav['ok']);
        $this->assertFalse($stav['pojistka']);
    }

    public function test_zdravi_hlasi_pojistku_portalu(): void
    {
        config(['mail.default' => 'log']);

        // simren:zdravi správce pošty většinou nevytvoří – pojistka se pozná i tak.
        $stav = $this->naProdukci(fn () => StavPosty::proZdravi());

        $this->assertFalse($stav['ok']);
        $this->assertTrue($stav['pojistka']);
        $this->assertSame('posta', $stav['mailer']);
        $this->assertSame('log', $stav['mailer_env']);
        // Portál podle začátku hlášky aplikaci sám znovu propojí (AppDiagnostics).
        $this->assertStringStartsWith('Aplikace není propojená', $stav['zprava']);
        $this->assertStringContainsString('MAIL_MAILER=posta', $stav['zprava']);

        // Po vytvoření správce pošty (pojistka přepsala mail.default) hlásí totéž.
        $this->naProdukci(fn () => $this->novySpravcePosty());
        $diagnostika = $this->naProdukci(fn () => Zdravi::diagnostika());
        $this->assertFalse($diagnostika['posta']['ok']);
        $this->assertTrue($diagnostika['posta']['pojistka']);
        $this->assertSame('log', $diagnostika['posta']['mailer_env']);

        // /zdravi (nasazení) kvůli tomu nespadne – jde o měkkou kontrolu.
        $this->assertTrue($diagnostika['ok']);
    }

    public function test_mimo_produkci_zdravi_pojistku_nehlasi(): void
    {
        config(['mail.default' => 'log']);

        $stav = StavPosty::proZdravi();

        $this->assertFalse($stav['pojistka']);
        $this->assertSame('log', $stav['mailer']);
        $this->assertStringNotContainsString('MAIL_MAILER', (string) $stav['zprava']);
    }

    public function test_vyslovne_zvoleny_mailer_log_na_produkci_neni_odeslany(): void
    {
        $this->naProdukci(fn () => Mail::mailer('log')->raw('Potvrzení objednávky', fn ($m) => $m->to('jana@pekarna.cz')->subject('Objednávka')));

        $log = MailLog::query()->sole();
        $this->assertSame(MailLog::STATUS_FAILED, $log->status);
        $this->assertStringContainsString('jen zapisují do logu', $log->error);

        // Lokálně / na testu zůstává „odesláno“ (log je tam záměr).
        Mail::mailer('log')->raw('Test', fn ($m) => $m->to('test@simren.cz')->subject('Test'));
        $this->assertSame(MailLog::STATUS_SENT, MailLog::query()->latest('id')->first()->status);
    }
}
