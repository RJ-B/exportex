<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Co aplikace dělá sama (AuditLogger::bezZaznamu), do Aktivity nepatří; ručně zapsané události ano. */
class AktivitaBezAutomatikyTest extends TestCase
{
    use RefreshDatabase;

    public function test_zmeny_v_bez_zaznamu_se_nezapisuji(): void
    {
        $pred = AuditLog::query()->count();

        AuditLogger::bezZaznamu(function () {
            User::query()->create(['jmeno' => 'Jan', 'prijmeni' => 'Novák', 'email' => 'jan@example.cz', 'password' => 'Tajne-heslo-1']);
            AuditLogger::record('test.rucne', null, 'Ručně zapsaná událost');
        });

        $this->assertSame(['test.rucne'], AuditLog::query()->skip($pred)->take(10)->pluck('event')->all());
        $this->assertTrue(AuditLogger::zapisujeZmeny());

        User::query()->create(['jmeno' => 'Eva', 'prijmeni' => 'Malá', 'email' => 'eva@example.cz', 'password' => 'Tajne-heslo-1']);
        $this->assertSame('user.created', AuditLog::query()->latest('id')->value('event'));
    }
}
