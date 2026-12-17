<?php

namespace App\Platby;

use App\Services\ErrorLogger;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Platby, které se zasekly a samy se neozvou (šablona 1.2.0).
 *
 * Většina selhání plateb jde do Chyb rovnou (ChybaBrany, overStav, e-mail
 * zákazníkovi). Tohle hlídá to, co žádnou výjimku nevyhodí – platba prostě
 * visí: brána se k ní nevyjádřila déle, než se ověřuje (`platby.overovat_nejdele`),
 * takže ji už nikdo nezkontroluje. Zapíše se jako chyba kategorie platby –
 * portál ji hlásí hned a kriticky. Jedna chyba na druh (počet je v hlášce
 * a normalizuje se), ne jedna na platbu.
 */
class HlidaniPlateb
{
    /** Po kolika hodinách čekání na bránu je platba „visící“. */
    public const VISI_HODIN = 24;

    public function zkontroluj(): int
    {
        $nalezeno = 0;

        try {
            $visi = Platba::query()
                ->whereIn('stav', [StavPlatby::Zalozena, StavPlatby::Ceka])
                ->whereNotNull('externi_id')
                ->where('created_at', '<', now()->subHours(max(self::VISI_HODIN, (int) config('platby.overovat_nejdele', 48))))
                ->where('created_at', '>', now()->subDays(30));

            if (Schema::hasTable('platby') && ($pocet = (clone $visi)->count()) > 0) {
                $nalezeno += $pocet;
                $this->zapis(
                    __('platby.platby.platby_visi', ['pocet' => $pocet]),
                    ['platby' => (clone $visi)->limit(10)->pluck('verejne_id')->all()],
                );
            }
        } catch (Throwable $e) {
            app(ErrorLogger::class)->capture($e, [], ErrorLogger::PLATBY);
        }

        return $nalezeno + $this->predplatne();
    }

    /** Předplatné kartou (SaaS) – v šabloně bez předplatného nic. */
    protected function predplatne(): int
    {
        return 0;
    }

    /** @param  array<string, mixed>  $kontext */
    protected function zapis(string $zprava, array $kontext): void
    {
        app(ErrorLogger::class)->capture(new PlatbaVisi($zprava), $kontext, ErrorLogger::PLATBY);
    }
}
