<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\NastrojObsahu;
use App\Mcp\Obsah\ObsahWebu;
use Illuminate\Support\Facades\Storage;
use Simren\Mcp\Kontext;

/** Všechny texty jednoho záznamu: pole, SEO, fotka s popisem, překlady, stav. */
class DetailObsahu extends NastrojObsahu
{
    public function nazev(): string
    {
        return 'detail_obsahu';
    }

    public function titulek(): string
    {
        return __('mcp_web.detail_obsahu.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.detail_obsahu.popis');
    }

    public function opravneni(): string
    {
        return 'cteni';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['druh', 'id'],
            'additionalProperties' => false,
            'properties' => ['druh' => $this->vlastnostDruhu(), 'id' => $this->vlastnostId()],
        ];
    }

    public function over(array $argumenty): void
    {
        ObsahWebu::druh($argumenty['druh'] ?? null)->najdi($argumenty['id'] ?? null);
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $druh = ObsahWebu::druh($argumenty['druh']);
        $zaznam = $druh->najdi($argumenty['id']);
        $hodnota = fn (?string $sloupec) => $sloupec ? ((string) $zaznam->getAttribute($sloupec) ?: '–') : '–';

        $radky = [
            __('mcp_web.detail_obsahu.hlavicka', ['druh' => $druh->nazev(), 'zaznam' => $druh->titulek($zaznam), 'stav' => $druh->stav($zaznam)]),
            __('mcp_web.detail_obsahu.adresa', ['adresa' => $druh->adresa($zaznam) ?? '–']),
            '',
        ];

        foreach ($druh->pole() as $pole => $max) {
            $radky[] = __('mcp_web.detail_obsahu.pole', ['pole' => $pole, 'max' => $max, 'html' => $druh->jeHtml($pole) ? ' HTML' : '']);
            $radky[] = $hodnota($pole);
        }

        foreach ($druh->seo() as $co => $sloupec) {
            $radky[] = ($co === 'titulek' ? __('mcp_web.detail_obsahu.seo_titulek') : __('mcp_web.detail_obsahu.seo_popis')).': '.$hodnota($sloupec);
        }

        if ($sloupec = $druh->sloupecFotky()) {
            $cesta = (string) $zaznam->getAttribute($sloupec);
            $radky[] = __('mcp_web.detail_obsahu.fotka', ['adresa' => $cesta === '' ? '–' : Storage::disk('public')->url($cesta), 'alt' => $hodnota($druh->sloupecAltu())]);
        }

        foreach ($druh->preklady() as $jazyk => $sloupce) {
            $radky[] = '';
            $radky[] = __('mcp_web.detail_obsahu.preklad', ['jazyk' => $jazyk]);

            foreach ($sloupce as $pole => $sloupecPrekladu) {
                $radky[] = '- '.$pole.': '.$hodnota($sloupecPrekladu);
            }
        }

        return implode("\n", $radky);
    }
}
