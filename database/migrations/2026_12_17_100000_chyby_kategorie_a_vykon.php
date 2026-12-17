<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Šablona 1.2.0 – chyby a výkon pro portál Sim&Ren.
 *
 * 1. `error_logs.kategorie` (platby → portál hlásí hned) a `otisk_drive`.
 * 2. Otisk bez čísla řádku: stávající chyby se přepočítají, ať se po nasazení
 *    neobjeví jako nové. Původní otisk zůstane v `otisk_drive` – portál podle
 *    něj převezme starý incident. Dvě chyby, které se tím sejdou (stejná hláška
 *    na jiném řádku), se sloučí: počty se sečtou, druhý řádek se označí jako
 *    vyřešený (nic se nemaže).
 * 3. Tabulky měření výkonu (MereniVykonu): trasy po dnech a pomalé / opakované dotazy.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('error_logs')) {
            Schema::table('error_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('error_logs', 'kategorie')) {
                    $table->string('kategorie', 32)->nullable()->index();
                }

                if (! Schema::hasColumn('error_logs', 'otisk_drive')) {
                    $table->string('otisk_drive', 64)->nullable();
                }
            });

            $this->otiskBezRadku();
        }

        if (! Schema::hasTable('vykon_tras')) {
            Schema::create('vykon_tras', function (Blueprint $table) {
                $table->id();
                $table->date('den');
                $table->string('trasa', 191);
                $table->unsignedInteger('pocet')->default(0);
                $table->unsignedBigInteger('soucet_ms')->default(0);
                $table->unsignedInteger('max_ms')->default(0);
                // Histogram doby odpovědi k0–k11 (MereniVykonu::KOSE) – z něj p50 a p95.
                for ($i = 0; $i < 12; $i++) {
                    $table->unsignedInteger('k'.$i)->default(0);
                }
                $table->unsignedBigInteger('dotazy')->default(0);
                $table->unsignedInteger('dotazy_max')->default(0);
                $table->unsignedBigInteger('dotazy_ms')->default(0);
                $table->unsignedInteger('opakovane')->default(0);   // požadavky s N+1
                $table->unsignedInteger('chyby')->default(0);       // odpovědi 5xx
                $table->unsignedInteger('pamet_max_mb')->default(0);
                $table->timestamps();

                $table->unique(['den', 'trasa']);
            });
        }

        if (! Schema::hasTable('vykon_dotazy')) {
            Schema::create('vykon_dotazy', function (Blueprint $table) {
                $table->id();
                $table->char('otisk', 64)->unique();
                $table->string('druh', 16);                         // pomaly | opakovany
                $table->text('sql');
                $table->string('misto')->nullable();                // app/…/Soubor.php:řádek
                $table->string('trasa', 191)->nullable();
                $table->unsignedInteger('pocet')->default(0);       // kolikrát se to stalo
                $table->unsignedInteger('max_ms')->default(0);
                $table->unsignedInteger('max_opakovani')->default(0);
                $table->timestamp('poprve')->nullable();
                $table->timestamp('naposledy')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vykon_dotazy');
        Schema::dropIfExists('vykon_tras');
    }

    private function otiskBezRadku(): void
    {
        $reseni = Schema::hasColumn('error_logs', 'resolution_note');
        $novy = [];

        foreach (DB::table('error_logs')->orderByDesc('last_seen_at')->orderByDesc('id')->get() as $radek) {
            $otisk = self::otisk((string) $radek->exception, (string) $radek->file, (string) $radek->message);

            if ($otisk === $radek->fingerprint) {
                $novy[$otisk] ??= $radek->id;

                continue;
            }

            if (! isset($novy[$otisk]) && ! DB::table('error_logs')->where('fingerprint', $otisk)->exists()) {
                DB::table('error_logs')->where('id', $radek->id)->update(['fingerprint' => $otisk, 'otisk_drive' => $radek->fingerprint]);
                $novy[$otisk] = $radek->id;

                continue;
            }

            // Stejná chyba na jiném řádku – připočíst k té, která zůstává.
            $cil = $novy[$otisk] ?? DB::table('error_logs')->where('fingerprint', $otisk)->value('id');
            $hlavni = DB::table('error_logs')->where('id', $cil)->first();
            DB::table('error_logs')->where('id', $cil)->update([
                'occurrences' => (int) $hlavni->occurrences + (int) $radek->occurrences,
                'first_seen_at' => min(array_filter([$hlavni->first_seen_at, $radek->first_seen_at])) ?: null,
            ]);

            if ($radek->resolved_at === null) {
                DB::table('error_logs')->where('id', $radek->id)->update([
                    'resolved_at' => now(),
                    ...($reseni ? ['resolved_by_name' => 'Šablona 1.2.0', 'resolution_note' => 'Sloučeno se stejnou chybou (otisk bez čísla řádku).'] : []),
                ]);
            }
        }
    }

    /** Stejný otisk jako ErrorLogger::fingerprint – z uložené hlášky bez přilepeného kontextu. */
    public static function otisk(string $vyjimka, string $soubor, string $zprava): string
    {
        // ErrorLogger lepí kontext jako „ | {json}“ na konec hlášky.
        if (preg_match('/^(.*) \| (\{.*\})$/s', $zprava, $m) && json_decode($m[2], true) !== null) {
            $zprava = $m[1];
        }

        $normalized = preg_replace(
            ['/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '/[\w.+-]+@[\w-]+\.[\w.-]+/', '/\d+/'],
            ['UUID', 'EMAIL', 'N'],
            $zprava,
        );

        return hash('sha256', implode('|', [$vyjimka, $soubor, mb_substr((string) $normalized, 0, 200)]));
    }
};
