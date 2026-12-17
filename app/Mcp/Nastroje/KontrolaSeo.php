<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\DruhObsahu;
use App\Mcp\Obsah\ObsahWebu;
use App\Support\NastaveniWebu;
use App\Support\Seo\NastaveniSeo;
use Simren\Mcp\Kontext;
use Simren\Mcp\Nastroj;

/** SEO přehled: chybějící nebo špatně dlouhé titulky a popisy. */
class KontrolaSeo extends Nastroj
{
    public function nazev(): string
    {
        return 'kontrola_seo';
    }

    public function titulek(): string
    {
        return __('mcp.nastroje.kontrola_seo.titulek');
    }

    public function popis(): string
    {
        return __('mcp.nastroje.kontrola_seo.popis');
    }

    public function opravneni(): string
    {
        return 'cteni';
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $nalezy = [];
        $vychozi = (string) NastaveniWebu::get('meta_popis');

        if ($vychozi === '') {
            $nalezy[] = __('mcp.nastroje.kontrola_seo.chybi_vychozi_popis');
        } elseif (mb_strlen($vychozi) < 70 || mb_strlen($vychozi) > 160) {
            $nalezy[] = __('mcp.nastroje.kontrola_seo.delka_vychoziho', ['delka' => mb_strlen($vychozi)]);
        }

        foreach (NastaveniSeo::stranky() as $klic => $stranka) {
            $seo = NastaveniSeo::stranka($klic);

            if ($seo['popis'] === null) {
                $nalezy[] = __('mcp.nastroje.kontrola_seo.bez_popisu', ['klic' => $klic, 'nazev' => $stranka['nazev']]);
            } elseif (mb_strlen($seo['popis']) > 160) {
                $nalezy[] = __('mcp.nastroje.kontrola_seo.dlouhy_popis', ['klic' => $klic, 'delka' => mb_strlen($seo['popis'])]);
            }

            if ($seo['titulek'] !== null && mb_strlen($seo['titulek']) > 60) {
                $nalezy[] = __('mcp.nastroje.kontrola_seo.dlouhy_titulek', ['klic' => $klic, 'delka' => mb_strlen($seo['titulek'])]);
            }
        }

        foreach (ObsahWebu::druhy() as $klic => $druh) {
            $nalezy = [...$nalezy, ...$this->obsah($druh)];
        }

        return $nalezy === [] ? __('mcp.nastroje.kontrola_seo.v_poradku') : __('mcp.nastroje.kontrola_seo.nalezy')."\n- ".implode("\n- ", $nalezy);
    }

    /**
     * SEO záznamů jednoho druhu obsahu (jen publikované nebo bez publikace):
     * chybějící / dlouhý popis, dlouhý titulek, fotka bez popisu (alt).
     *
     * @return list<string>
     */
    private function obsah(DruhObsahu $druh): array
    {
        $nalezy = [];
        $seo = $druh->seo();

        foreach ($druh->filtrujStav($druh->dotaz(), 'publikovano')->limit(200)->get() as $zaznam) {
            $nazev = $druh->nazev().' '.$druh->titulek($zaznam);

            if (isset($seo['popis'])) {
                $popis = (string) $zaznam->getAttribute($seo['popis']);

                if ($popis === '') {
                    $nalezy[] = __('mcp_web.kontrola_seo.bez_popisu', ['zaznam' => $nazev]);
                } elseif (mb_strlen($popis) > 160) {
                    $nalezy[] = __('mcp_web.kontrola_seo.dlouhy_popis', ['zaznam' => $nazev, 'delka' => mb_strlen($popis)]);
                }
            }

            if (isset($seo['titulek']) && mb_strlen((string) $zaznam->getAttribute($seo['titulek'])) > 60) {
                $nalezy[] = __('mcp_web.kontrola_seo.dlouhy_titulek', ['zaznam' => $nazev, 'delka' => mb_strlen((string) $zaznam->getAttribute($seo['titulek']))]);
            }

            if ($druh->sloupecFotky() && $druh->sloupecAltu() && filled($zaznam->getAttribute($druh->sloupecFotky())) && blank($zaznam->getAttribute($druh->sloupecAltu()))) {
                $nalezy[] = __('mcp_web.kontrola_seo.bez_altu', ['zaznam' => $nazev]);
            }
        }

        return $nalezy;
    }
}
