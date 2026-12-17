<?php

namespace App\Mcp\Nastroje;

use App\Events\SekceWebuZmeneny;
use App\Support\SekceWebu;
use InvalidArgumentException;
use Simren\Mcp\Dopad;
use Simren\Mcp\Kontext;
use Simren\Mcp\Nastroj;
use Simren\Mcp\Opravneni;

/**
 * Zapne nebo vypne sekci webu (stránky sekce na webu jsou / nejsou) – jako
 * přepínač v Obsahu webu. Kritické: změna je hned vidět, schválí člověk.
 */
class ZobrazSekci extends Nastroj
{
    public function nazev(): string
    {
        return 'zobraz_sekci';
    }

    public function titulek(): string
    {
        return __('mcp_web.zobraz_sekci.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.zobraz_sekci.popis');
    }

    public function opravneni(): string
    {
        return Opravneni::KRITICKE;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['sekce', 'zapnout'],
            'additionalProperties' => false,
            'properties' => [
                'sekce' => ['type' => 'string', 'description' => __('mcp_web.zobraz_sekci.sekce')],
                'zapnout' => ['type' => 'boolean', 'description' => __('mcp_web.zobraz_sekci.zapnout')],
            ],
        ];
    }

    public function over(array $argumenty): void
    {
        $klic = (string) ($argumenty['sekce'] ?? '');

        if (! array_key_exists($klic, SekceWebu::vsechny())) {
            throw new InvalidArgumentException(__('mcp_web.zobraz_sekci.neznama', ['sekce' => $klic, 'seznam' => implode(', ', array_keys(SekceWebu::vsechny()))]));
        }

        if (! SekceWebu::vypnoutJde($klic)) {
            throw new InvalidArgumentException(__('mcp_web.zobraz_sekci.nejde', ['sekce' => $klic]));
        }

        if (! is_bool($argumenty['zapnout'] ?? null)) {
            throw new InvalidArgumentException(__('mcp_web.zobraz_sekci.zapnout'));
        }
    }

    public function shrnuti(array $argumenty): string
    {
        $nazev = SekceWebu::vsechny()[$argumenty['sekce'] ?? ''] ?? ($argumenty['sekce'] ?? '?');

        return ($argumenty['zapnout'] ?? false)
            ? __('mcp_web.zobraz_sekci.shrnuti_zapnout', ['sekce' => $nazev])
            : __('mcp_web.zobraz_sekci.shrnuti_vypnout', ['sekce' => $nazev]);
    }

    public function dopad(array $argumenty): Dopad
    {
        $klic = (string) ($argumenty['sekce'] ?? '');
        $nyni = SekceWebu::zapnuta($klic) ? __('mcp_web.sekce_webu.zapnuta') : __('mcp_web.sekce_webu.vypnuta');

        return new Dopad($this->shrnuti($argumenty).' '.__('mcp_web.zobraz_sekci.nyni', ['stav' => $nyni]));
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $kontext->zapisNastaveni('web.sekce.'.$argumenty['sekce'], $argumenty['zapnout'] ? '1' : '0', $this->shrnuti($argumenty));
        SekceWebuZmeneny::dispatch();

        return __('mcp.nastroje.ulozeno', ['pocet' => $kontext->polozky]);
    }
}
