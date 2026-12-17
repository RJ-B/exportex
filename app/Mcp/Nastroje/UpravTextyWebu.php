<?php

namespace App\Mcp\Nastroje;

use InvalidArgumentException;
use Simren\Mcp\Kontext;
use Simren\Mcp\Nastroj;

/** Upraví podtitulek, poznámku v patičce nebo výchozí popis webu. */
class UpravTextyWebu extends Nastroj
{
    public function nazev(): string
    {
        return 'uprav_texty_webu';
    }

    public function titulek(): string
    {
        return __('mcp.nastroje.uprav_texty_webu.titulek');
    }

    public function popis(): string
    {
        return __('mcp.nastroje.uprav_texty_webu.popis');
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
        $vlastnosti = [];

        foreach (TextyWebu::POLE as $pole => $max) {
            $vlastnosti[$pole] = ['type' => 'string', 'maxLength' => $max, 'description' => TextyWebu::nazevPole($pole)];
        }

        return ['type' => 'object', 'properties' => $vlastnosti, 'additionalProperties' => false];
    }

    public function over(array $argumenty): void
    {
        $zmeny = array_intersect_key($argumenty, TextyWebu::POLE);

        if ($zmeny === []) {
            throw new InvalidArgumentException(__('mcp.nastroje.uprav_texty_webu.nic'));
        }

        foreach ($zmeny as $pole => $text) {
            if (! is_string($text) || mb_strlen($text) > TextyWebu::POLE[$pole]) {
                throw new InvalidArgumentException(__('mcp.nastroje.prilis_dlouhe', ['pole' => $pole, 'max' => TextyWebu::POLE[$pole]]));
            }
        }
    }

    public function shrnuti(array $argumenty): string
    {
        return __('mcp.nastroje.uprav_texty_webu.shrnuti', ['pole' => implode(', ', array_map(fn ($p) => TextyWebu::nazevPole($p), array_keys(array_intersect_key($argumenty, TextyWebu::POLE))))]);
    }

    public function spust(array $argumenty, Kontext $kontext): string
    {
        foreach (array_intersect_key($argumenty, TextyWebu::POLE) as $pole => $text) {
            $text = trim(strip_tags((string) $text));
            $kontext->zapisNastaveni('web.'.$pole, $text === '' ? null : $text, __('mcp.nastroje.uprav_texty_webu.zmena', ['pole' => TextyWebu::nazevPole($pole), 'text' => mb_strimwidth($text, 0, 80, '…')]));
        }

        return __('mcp.nastroje.ulozeno', ['pocet' => $kontext->polozky]);
    }
}
