<?php

namespace Tests\Feature;

use App\Filament\Resources\Uzivatele\UzivatelResource;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Auth\Pages\PasswordReset\ResetPassword as StrankaNastaveniHesla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Odkaz na nastavení hesla od správce: česky, platí 24 hodin, platí jen poslední zaslaný. */
class OdkazNaHesloTest extends TestCase
{
    use RefreshDatabase;

    private function odkaz(User $u): array
    {
        $url = null;
        Notification::fake();
        UzivatelResource::posliOdkaz($u);
        Notification::assertSentTo($u, ResetPassword::class, function (ResetPassword $n) use ($u, &$url) {
            $zprava = $n->toMail($u);
            $url = $zprava->actionUrl;
            $this->assertSame('Nastavení hesla', $zprava->subject);
            $this->assertStringContainsString('Odkaz platí 24 hodin', implode(' ', $zprava->outroLines));

            return true;
        });
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        return $q;
    }

    private function nastav(array $q): mixed
    {
        $heslo = Str::random(20);

        return Livewire::withQueryParams($q)->test(StrankaNastaveniHesla::class)
            ->set('password', $heslo)
            ->set('passwordConfirmation', $heslo)
            ->call('resetPassword');
    }

    public function test_odkaz_plati_24_hodin_a_jen_posledni(): void
    {
        $u = User::forceCreate(['email' => 'eva@example.cz', 'jmeno' => 'Eva', 'prijmeni' => 'Svobodová', 'role' => 'admin', 'password' => null]);

        // Starší odkaz neplatí, když mezitím přišel novější.
        $prvni = $this->odkaz($u);
        $this->travel(1)->minutes();
        $druhy = $this->odkaz($u);
        $this->nastav($prvni)->assertNotified(__('passwords.token'));
        $this->assertNull($u->fresh()->password);

        // Po 1 h 41 min (jako u skutečného případu) odkaz ještě platí.
        $this->travel(101)->minutes();
        $this->nastav($druhy)->assertHasNoErrors()->assertNotified(__('passwords.reset'));
        $this->assertNotNull($u->fresh()->password);
    }

    public function test_po_24_hodinach_odkaz_neplati(): void
    {
        $u = User::forceCreate(['email' => 'petr@example.cz', 'jmeno' => 'Petr', 'prijmeni' => 'Dvořák', 'role' => 'admin', 'password' => null]);
        $q = $this->odkaz($u);

        $this->travel(25)->hours();
        $this->nastav($q)->assertNotified(__('passwords.token'));
        $this->assertNull($u->fresh()->password);
    }
}
