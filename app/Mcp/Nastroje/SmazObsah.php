<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\NastrojObsahu;
use App\Mcp\Obsah\ObsahWebu;
use InvalidArgumentException;
use Simren\Mcp\Dopad;
use Simren\Mcp\Kontext;
use Simren\Mcp\Opravneni;

/**
 * Smaže záznamy (i hromadně) – kritické, jen návrhem schváleným v administraci.
 * Vratně: SoftDeletes se jen označí, jinak se řádek uloží do Změn od AI.
 * Události modelu se při mazání nespouští, aby soubory (fotky) zůstaly na disku
 * a Vrátit vrátil záznam celý.
 */
class SmazObsah extends NastrojObsahu
{
    public function nazev(): string
    {
        return 'smaz_obsah';
    }

    public function titulek(): string
    {
        return __('mcp_web.smaz_obsah.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.smaz_obsah.popis');
    }

    public function opravneni(): string
    {
        return Opravneni::KRITICKE;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['druh', 'ids'],
            'additionalProperties' => false,
            'properties' => ['druh' => $this->vlastnostDruhu(), 'ids' => $this->vlastnostIds()],
        ];
    }

    public function over(array $argumenty): void
    {
        $druh = ObsahWebu::druh($argumenty['druh'] ?? null);

        if (! $druh->mazat()) {
            throw new InvalidArgumentException(__('mcp_web.smaz_obsah.nejde', ['druh' => $druh->nazev()]));
        }

        $this->zaznamy($druh, $argumenty['ids'] ?? []);
    }

    public function shrnuti(array $argumenty): string
    {
        $druh = rescue(fn () => ObsahWebu::druh($argumenty['druh'] ?? null), null, false);

        return __('mcp_web.smaz_obsah.shrnuti', ['pocet' => count((array) ($argumenty['ids'] ?? [])), 'druh' => $druh?->nazev() ?? '?']);
    }

    public function dopad(array $argumenty): Dopad
    {
        $druh = ObsahWebu::druh($argumenty['druh'] ?? null);
        $zaznamy = $this->zaznamy($druh, $argumenty['ids'] ?? []);

        return new Dopad(
            $this->shrnuti($argumenty),
            pocet: $zaznamy->count(),
            polozky: $zaznamy->map(fn ($z) => $druh->titulek($z).' ('.$druh->stav($z).')')->all(),
        );
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $druh = ObsahWebu::druh($argumenty['druh']);

        foreach ($this->zaznamy($druh, $argumenty['ids']) as $zaznam) {
            $popis = __('mcp_web.smaz_obsah.smazano', ['zaznam' => $druh->titulek($zaznam), 'druh' => $druh->nazev()]);
            $zaznam::withoutEvents(fn () => $kontext->smazModel($zaznam, $popis));
        }

        return __('mcp_web.smaz_obsah.hotovo', ['pocet' => $kontext->polozky]);
    }
}
