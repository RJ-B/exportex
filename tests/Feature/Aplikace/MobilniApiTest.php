<?php

namespace Tests\Feature\Aplikace;

use App\Aplikace\ObnovaHeslaAplikace;
use App\Models\User;
use App\Support\Zdravi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Doplněk Mobilní aplikace (docs/mobilni-api.md): API /api/v1 s kontraktem simren-api-starter –
 * přihlášení s tokenem, druhý krok, účet a jeho smazání, zapomenuté heslo, verze aplikace,
 * zařízení pro push, chyby aplikace a odkazy do aplikace.
 */
class MobilniApiTest extends TestCase
{
    use RefreshDatabase;

    private const HESLO = 'test-Jana-2026';

    /** Doplněk se čte při startu aplikace (routy, migrace) – proto env před setUp(). */
    public function createApplication()
    {
        putenv('SABLONA_DOPLNEK_MOBIL=1');

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('zarizeni_aplikace')) {
            foreach (glob(database_path('migrations/mobil/*.php')) as $migrace) {
                (require $migrace)->up();
            }
        }
    }

    protected function tearDown(): void
    {
        putenv('SABLONA_DOPLNEK_MOBIL');
        parent::tearDown();
    }

    private function s(?string $token): static
    {
        // V testu běží všechny požadavky v jedné aplikaci – guardy si jinak pamatují předchozího přihlášeného.
        $this->app['auth']->forgetGuards();

        return $token ? $this->withHeader('Authorization', 'Bearer '.$token) : $this;
    }

    private function jana(array $udaje = []): User
    {
        return User::factory()->create(['jmeno' => 'Jana', 'prijmeni' => 'Nováková', 'email' => 'jana@example.cz', 'password' => self::HESLO, ...$udaje]);
    }

    public function test_prihlaseni_ja_a_odhlaseni(): void
    {
        $this->jana();

        $this->postJson('/api/v1/prihlaseni', ['email' => 'jana@example.cz', 'heslo' => 'spatne-heslo'])->assertJsonValidationErrors('email');
        $token = $this->postJson('/api/v1/prihlaseni', ['email' => 'jana@example.cz', 'heslo' => self::HESLO, 'zarizeni' => 'iPhone'])
            ->assertOk()->assertJsonPath('uzivatel.jmeno', 'Jana')->assertJsonPath('uzivatel.prijmeni', 'Nováková')
            ->assertJsonPath('uzivatel.ma_heslo', true)->json('token');

        $this->s($token)->getJson('/api/v1/ja')->assertOk()->assertJsonPath('uzivatel.email', 'jana@example.cz');
        $this->s($token)->postJson('/api/v1/odhlaseni')->assertNoContent();
        $this->s($token)->getJson('/api/v1/ja')->assertUnauthorized()->assertJsonStructure(['message']);
    }

    public function test_druhy_krok_authenticatorem(): void
    {
        $tajemstvi = (new Google2FA)->generateSecretKey();
        $this->jana()->forceFill(['app_authentication_secret' => $tajemstvi])->save();

        $odpoved = $this->postJson('/api/v1/prihlaseni', ['email' => 'jana@example.cz', 'heslo' => self::HESLO])
            ->assertOk()->assertJsonPath('druhy_krok', true)->assertJsonMissingPath('token');
        $this->postJson('/api/v1/prihlaseni/druhy-krok', ['vyzva' => $odpoved->json('vyzva'), 'kod' => '000000'])->assertJsonValidationErrors('kod');
        $this->postJson('/api/v1/prihlaseni/druhy-krok', ['vyzva' => $odpoved->json('vyzva'), 'kod' => (new Google2FA)->getCurrentOtp($tajemstvi)])
            ->assertOk()->assertJsonStructure(['token', 'uzivatel']);
    }

    public function test_socialni_prihlaseni_bez_nastaveni_503(): void
    {
        config(['services.google.client_ids' => '']);

        $this->postJson('/api/v1/prihlaseni/socialni', ['poskytovatel' => 'google', 'id_token' => 'x'])
            ->assertStatus(503)->assertJsonPath('udrzba', false);
    }

    public function test_smazani_uctu_s_heslem_spravce_ne(): void
    {
        $jana = $this->jana();
        $token = $jana->createToken('test')->plainTextToken;
        $this->s($token)->postJson('/api/v1/zarizeni', ['token' => 'fcm-token-telefonu', 'platforma' => 'ios', 'verze_aplikace' => '1.0.0'])->assertOk();

        $this->s($token)->deleteJson('/api/v1/ja', ['heslo' => 'spatne-heslo'])->assertJsonValidationErrors('heslo');
        $this->s($token)->deleteJson('/api/v1/ja', ['heslo' => self::HESLO])->assertNoContent();
        $this->assertNull(User::query()->find($jana->id));
        $this->assertDatabaseCount('zarizeni_aplikace', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $spravce = User::factory()->create(['role' => 'admin']);
        $this->s($spravce->createToken('test')->plainTextToken)->deleteJson('/api/v1/ja', ['heslo' => 'password'])->assertForbidden();
    }

    public function test_zapomenute_heslo_a_obnova_v_aplikaci(): void
    {
        Notification::fake();
        $jana = $this->jana();
        $stary = $jana->createToken('test')->plainTextToken;

        // Stejná odpověď pro účet, který neexistuje.
        $neni = $this->postJson('/api/v1/zapomenute-heslo', ['email' => 'nikdo@example.cz'])->assertOk()->json('message');
        $this->postJson('/api/v1/zapomenute-heslo', ['email' => 'jana@example.cz'])->assertOk()->assertJsonPath('message', $neni);

        $token = null;
        Notification::assertSentTo($jana, ObnovaHeslaAplikace::class, function (ObnovaHeslaAplikace $n) use (&$token, $jana) {
            $token = $n->token;

            return str_contains((string) $n->toMail($jana)->actionUrl, '/obnova-hesla/'.$n->token);
        });

        // Bez aplikace odkaz vede na obnovu hesla na webu.
        $this->get('/obnova-hesla/'.$token.'?email=jana@example.cz')->assertRedirectContains('/admin/password-reset/reset');

        $this->postJson('/api/v1/obnova-hesla', ['email' => 'jana@example.cz', 'token' => $token, 'heslo' => 'Nove-heslo-2026', 'heslo_confirmation' => 'Nove-heslo-2026'])->assertOk();
        $this->s($stary)->getJson('/api/v1/ja')->assertUnauthorized();
        $this->postJson('/api/v1/prihlaseni', ['email' => 'jana@example.cz', 'heslo' => 'Nove-heslo-2026'])->assertOk();
    }

    public function test_verze_aplikace_a_stary_build_426(): void
    {
        config(['aplikace.platformy.ios' => ['minimalni' => '1.2.0', 'nejnovejsi' => '1.3.0', 'odkaz' => null], 'aplikace.min_build' => 1000401]);

        $this->withHeader('X-App-Build', '1000401')->getJson('/api/v1/verze-aplikace?platforma=ios&verze=1.1.0')->assertOk()->assertJsonPath('aktualizace', 'povinna');
        $this->withHeader('X-App-Build', '1000401')->getJson('/api/v1/verze-aplikace?platforma=ios&verze=1.2.5')->assertJsonPath('aktualizace', 'doporucena');
        $this->withHeader('X-App-Build', '1000300')->getJson('/api/v1/verze-aplikace?platforma=ios&verze=1.0.0')->assertStatus(426)->assertJsonPath('kod', 'aktualizace');
        // Starý build dostane 426 i bez platného tokenu (ne 401).
        $this->withHeader('X-App-Build', '1000300')->getJson('/api/v1/ja')->assertStatus(426);
    }

    public function test_chyby_aplikace_a_informace(): void
    {
        $this->postJson('/api/v1/chyby-aplikace', ['platforma' => 'android', 'typ' => 'StateError', 'zprava' => 'Bad state', 'trasa' => '#0 main (package:app/main.dart:12:5)'])->assertNoContent();
        $this->assertDatabaseHas('error_logs', ['exception' => 'mobil/android: StateError', 'method' => 'MOBIL', 'file' => 'package:app/main.dart', 'line' => 12]);

        $this->getJson('/api/v1/informace')->assertOk()->assertJsonPath('ochrana_udaju', route('ochrana-udaju'));
        $this->getJson('/api/v1/oznameni')->assertOk()->assertJsonPath('oznameni', []);
    }

    public function test_odkazy_do_aplikace_a_zdravi(): void
    {
        config(['aplikace.odkazy' => [...config('aplikace.odkazy'), 'apple_team' => 'THY5T4ZP37', 'apple_bundle' => 'cz.simren.app', 'package' => 'cz.simren.app',
            'android_otisky' => 'ab:'.str_repeat('cd:', 30).'ef']]);

        $this->getJson('/.well-known/apple-app-site-association')->assertOk()
            ->assertJsonPath('applinks.details.1.appID', 'THY5T4ZP37.cz.simren.app')
            ->assertJsonPath('applinks.details.1.paths', ['/obnova-hesla/*']);
        $this->getJson('/.well-known/assetlinks.json')->assertOk()->assertJsonPath('0.target.package_name', 'cz.simren.app');
        $this->assertSame(['zapnuto' => true, 'cesty' => ['/obnova-hesla/*'], 'ios' => true, 'android' => true], Zdravi::diagnostika()['odkazy_aplikace']);
    }
}
