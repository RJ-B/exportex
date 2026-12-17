<?php

namespace App\Mcp\Nastroje;

use App\Support\Seo\NastaveniSeo;
use InvalidArgumentException;
use Simren\Mcp\Kontext;
use Simren\Mcp\Nastroj;

/** Vlastní titulek a popis stránky pro vyhledávače (SEO a měření → Stránky webu). */
class UpravSeoStranky extends Nastroj
{
    public function nazev(): string
    {
        return 'uprav_seo_stranky';
    }

    public function titulek(): string
    {
        return __('mcp.nastroje.uprav_seo_stranky.titulek');
    }

    public function popis(): string
    {
        return __('mcp.nastroje.uprav_seo_stranky.popis');
    }

    public function opravneni(): string
    {
        return 'obsah';
    }

    public function zapisuje(): bool
    {
        return true;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['stranka'],
            'additionalProperties' => false,
            'properties' => [
                'stranka' => ['type' => 'string', 'description' => __('mcp.nastroje.uprav_seo_stranky.stranka')],
                'titulek' => ['type' => 'string', 'maxLength' => 70, 'description' => __('mcp.nastroje.uprav_seo_stranky.titulek_pole')],
                'popis' => ['type' => 'string', 'maxLength' => 200, 'description' => __('mcp.nastroje.uprav_seo_stranky.popis_pole')],
            ],
        ];
    }

    public function over(array $argumenty): void
    {
        $stranka = (string) ($argumenty['stranka'] ?? '');

        if (! array_key_exists($stranka, NastaveniSeo::stranky())) {
            throw new InvalidArgumentException(__('mcp.nastroje.uprav_seo_stranky.neznama', ['stranka' => $stranka, 'seznam' => implode(', ', array_keys(NastaveniSeo::stranky()))]));
        }

        if (! isset($argumenty['titulek']) && ! isset($argumenty['popis'])) {
            throw new InvalidArgumentException(__('mcp.nastroje.uprav_seo_stranky.nic'));
        }

        foreach (['titulek' => 70, 'popis' => 200] as $pole => $max) {
            if (isset($argumenty[$pole]) && (! is_string($argumenty[$pole]) || mb_strlen($argumenty[$pole]) > $max)) {
                throw new InvalidArgumentException(__('mcp.nastroje.prilis_dlouhe', ['pole' => $pole, 'max' => $max]));
            }
        }
    }

    public function shrnuti(array $argumenty): string
    {
        return __('mcp.nastroje.uprav_seo_stranky.shrnuti', ['stranka' => $argumenty['stranka'] ?? '', 'titulek' => $argumenty['titulek'] ?? '–', 'popis' => mb_strimwidth((string) ($argumenty['popis'] ?? '–'), 0, 120, '…')]);
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        $stranky = (array) NastaveniSeo::get('stranky');
        $klic = (string) $argumenty['stranka'];
        $stranka = (array) ($stranky[$klic] ?? []);

        foreach (['titulek', 'popis'] as $pole) {
            if (isset($argumenty[$pole])) {
                $stranka[$pole] = trim(strip_tags((string) $argumenty[$pole]));
            }
        }

        $stranky[$klic] = array_filter($stranka, 'filled');
        $stranky = array_filter($stranky);
        $json = $stranky === [] ? null : json_encode($stranky, JSON_UNESCAPED_UNICODE);

        $kontext->zapisNastaveni('seo.stranky', $json, $this->shrnuti($argumenty));

        return __('mcp.nastroje.ulozeno', ['pocet' => $kontext->polozky]);
    }
}
