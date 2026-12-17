<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\NastrojObsahu;
use App\Mcp\Obsah\ObsahWebu;
use Simren\Mcp\Kontext;

/** Druhy obsahu webu s počty, nebo seznam záznamů jednoho druhu (hledání, stav). */
class SeznamObsahu extends NastrojObsahu
{
    private const LIMIT = 50;

    public function nazev(): string
    {
        return 'seznam_obsahu';
    }

    public function titulek(): string
    {
        return __('mcp_web.seznam_obsahu.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.seznam_obsahu.popis');
    }

    public function opravneni(): string
    {
        return 'cteni';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'druh' => $this->vlastnostDruhu(),
                'hledat' => ['type' => 'string', 'maxLength' => 100, 'description' => __('mcp_web.seznam_obsahu.hledat')],
                'stav' => ['type' => 'string', 'enum' => ['vse', 'publikovano', 'nepublikovano'], 'description' => __('mcp_web.seznam_obsahu.stav')],
            ],
        ];
    }

    public function over(array $argumenty): void
    {
        if (isset($argumenty['druh'])) {
            ObsahWebu::druh($argumenty['druh']);
        }
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        if (! isset($argumenty['druh'])) {
            $radky = [__('mcp_web.seznam_obsahu.druhy')];

            foreach (ObsahWebu::druhy() as $klic => $druh) {
                $radky[] = __('mcp_web.seznam_obsahu.druh', [
                    'klic' => $klic, 'nazev' => $druh->nazev(), 'pocet' => $druh->dotaz()->count(),
                    'nepublikovano' => $druh->maPublikaci() ? $druh->filtrujStav($druh->dotaz(), 'nepublikovano')->count() : '–',
                ]);
            }

            return implode("\n", $radky);
        }

        $druh = ObsahWebu::druh($argumenty['druh']);
        $dotaz = $druh->filtrujStav($druh->dotaz(), (string) ($argumenty['stav'] ?? 'vse'));

        if (filled($hledat = trim((string) ($argumenty['hledat'] ?? '')))) {
            $dotaz->where($druh->sloupecTitulku(), 'like', '%'.addcslashes($hledat, '%_\\').'%');
        }

        $celkem = (clone $dotaz)->count();
        $zaznamy = $dotaz->orderBy($druh->razeni())->limit(self::LIMIT)->get();

        if ($zaznamy->isEmpty()) {
            return __('mcp_web.seznam_obsahu.nic', ['druh' => $druh->nazev()]);
        }

        $radky = [__('mcp_web.seznam_obsahu.zaznamy', ['druh' => $druh->nazev(), 'pocet' => $celkem])];

        foreach ($zaznamy as $zaznam) {
            $radky[] = '- '.$druh->titulek($zaznam).' | '.$druh->stav($zaznam).($druh->adresa($zaznam) ? ' | '.$druh->adresa($zaznam) : '');
        }

        if ($celkem > self::LIMIT) {
            $radky[] = __('mcp_web.seznam_obsahu.dalsi', ['pocet' => $celkem - self::LIMIT]);
        }

        return implode("\n", $radky);
    }
}
