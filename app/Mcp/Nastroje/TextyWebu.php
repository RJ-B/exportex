<?php

namespace App\Mcp\Nastroje;

use App\Support\NastaveniWebu;
use App\Support\Seo\NastaveniSeo;
use Simren\Mcp\Kontext;
use Simren\Mcp\Nastroj;

/** Texty webu, které AI smí upravit (podtitulek, patička, popisy stránek). */
class TextyWebu extends Nastroj
{
    /** Pole Hlavičky a patičky, která AI smí měnit, a jejich největší délka. */
    public const POLE = ['tagline' => 160, 'paticka_poznamka' => 500, 'meta_popis' => 300];

    /** Název pole pro člověka (klíče překladu vypsané, ať je kontrola jazyků najde). */
    public static function nazevPole(string $pole): string
    {
        return match ($pole) {
            'tagline' => __('mcp.pole.tagline'),
            'paticka_poznamka' => __('mcp.pole.paticka_poznamka'),
            'meta_popis' => __('mcp.pole.meta_popis'),
            default => $pole,
        };
    }

    public function nazev(): string
    {
        return 'texty_webu';
    }

    public function titulek(): string
    {
        return __('mcp.nastroje.texty_webu.titulek');
    }

    public function popis(): string
    {
        return __('mcp.nastroje.texty_webu.popis');
    }

    public function opravneni(): string
    {
        return 'cteni';
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $radky = [__('mcp.nastroje.texty_webu.obecne')];

        foreach (array_keys(self::POLE) as $pole) {
            $radky[] = '- '.$pole.' ('.self::nazevPole($pole).'): '.(NastaveniWebu::get($pole) ?: '–');
        }

        $radky[] = '';
        $radky[] = __('mcp.nastroje.texty_webu.stranky');

        foreach (NastaveniSeo::stranky() as $klic => $stranka) {
            $seo = NastaveniSeo::stranka($klic);
            $radky[] = __('mcp.nastroje.texty_webu.stranka', [
                'klic' => $klic, 'nazev' => $stranka['nazev'], 'adresa' => $stranka['adresa'],
                'titulek' => $seo['titulek'] ?? '–', 'popis' => $seo['popis'] ?? '–',
            ]);
        }

        return implode("\n", $radky);
    }
}
