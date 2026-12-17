<?php

namespace App\Mcp\Nastroje;

use App\Mcp\Obsah\NastrojObsahu;
use App\Mcp\Obsah\ObsahWebu;
use InvalidArgumentException;
use Simren\Mcp\Dopad;
use Simren\Mcp\Kontext;
use Simren\Mcp\Opravneni;

/** Zveřejní nebo skryje záznamy na webu (i hromadně). Kritické – schválí člověk. */
class PublikujObsah extends NastrojObsahu
{
    public function nazev(): string
    {
        return 'publikuj_obsah';
    }

    public function titulek(): string
    {
        return __('mcp_web.publikuj_obsah.titulek');
    }

    public function popis(): string
    {
        return __('mcp_web.publikuj_obsah.popis');
    }

    public function opravneni(): string
    {
        return Opravneni::KRITICKE;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['druh', 'ids', 'publikovat'],
            'additionalProperties' => false,
            'properties' => [
                'druh' => $this->vlastnostDruhu(),
                'ids' => $this->vlastnostIds(),
                'publikovat' => ['type' => 'boolean', 'description' => __('mcp_web.publikuj_obsah.publikovat')],
            ],
        ];
    }

    public function over(array $argumenty): void
    {
        $druh = ObsahWebu::druh($argumenty['druh'] ?? null);

        if (! $druh->maPublikaci()) {
            throw new InvalidArgumentException(__('mcp_web.publikuj_obsah.bez_publikace', ['druh' => $druh->nazev()]));
        }

        if (! is_bool($argumenty['publikovat'] ?? null)) {
            throw new InvalidArgumentException(__('mcp_web.publikuj_obsah.publikovat'));
        }

        $this->zaznamy($druh, $argumenty['ids'] ?? []);
    }

    public function shrnuti(array $argumenty): string
    {
        $druh = rescue(fn () => ObsahWebu::druh($argumenty['druh'] ?? null), null, false);
        $pocet = count((array) ($argumenty['ids'] ?? []));

        return ($argumenty['publikovat'] ?? false)
            ? __('mcp_web.publikuj_obsah.shrnuti_zverejnit', ['pocet' => $pocet, 'druh' => $druh?->nazev() ?? '?'])
            : __('mcp_web.publikuj_obsah.shrnuti_skryt', ['pocet' => $pocet, 'druh' => $druh?->nazev() ?? '?']);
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
        $publikovat = (bool) $argumenty['publikovat'];

        foreach ($this->zaznamy($druh, $argumenty['ids']) as $zaznam) {
            if ($druh->publikovano($zaznam) === $publikovat) {
                continue;
            }

            $kontext->zapisModel($zaznam, $druh->hodnotyPublikace($publikovat), $publikovat
                ? __('mcp_web.publikuj_obsah.zverejneno', ['zaznam' => $druh->titulek($zaznam), 'druh' => $druh->nazev()])
                : __('mcp_web.publikuj_obsah.skryto', ['zaznam' => $druh->titulek($zaznam), 'druh' => $druh->nazev()]));
        }

        return __('mcp.nastroje.ulozeno', ['pocet' => $kontext->polozky]);
    }
}
