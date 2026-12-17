<?php

namespace App\Mcp\Nastroje;

use App\Support\SekceWebu as Sekce;
use Simren\Mcp\Kontext;
use Simren\Mcp\Nastroj;

/** Sekce webu (Obsah webu): zapnuté / vypnuté, pořadí v menu a adresy. */
class SekceWebu extends Nastroj
{
    public function nazev(): string
    {
        return 'sekce_webu';
    }

    public function titulek(): string
    {
        return __('mcp_web.sekce_webu.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.sekce_webu.popis');
    }

    public function opravneni(): string
    {
        return 'cteni';
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $vsechny = Sekce::vsechny();

        if ($vsechny === []) {
            return __('mcp_web.sekce_webu.zadne');
        }

        $radky = [__('mcp_web.sekce_webu.seznam')];

        foreach ($vsechny as $klic => $nazev) {
            $radky[] = __('mcp_web.sekce_webu.sekce', [
                'klic' => $klic, 'nazev' => $nazev,
                'stav' => Sekce::zapnuta($klic) ? __('mcp_web.sekce_webu.zapnuta') : __('mcp_web.sekce_webu.vypnuta'),
                'vypnout' => Sekce::vypnoutJde($klic) ? '' : ' '.__('mcp_web.sekce_webu.nejde_vypnout'),
            ]);
        }

        return implode("\n", $radky);
    }
}
