<?php

namespace App\Console\Commands;

use App\Support\RychlostWebu;
use Illuminate\Console\Command;
use Throwable;

/**
 * Velké PNG/JPG v public/ převede na WebP vedle originálu (originál zůstane –
 * může ho používat og:image nebo JSON-LD). Odkazy v šablonách na .webp
 * přepiš sám; RychlostWebuTest pak hlídá, že nic velkého bez WebP nepřibude.
 */
class ObrazkyWebp extends Command
{
    protected $signature = 'simren:obrazky-webp';

    protected $description = 'Převede velké obrázky v public/ na WebP (rychlejší načtení webu, LCP)';

    public function handle(): int
    {
        $soubory = RychlostWebu::velkeBezWebp();

        if ($soubory === []) {
            $this->info('Žádný velký obrázek bez WebP.');

            return self::SUCCESS;
        }

        foreach ($soubory as $cesta) {
            try {
                $puvodni = filesize(public_path($cesta));
                $webp = RychlostWebu::prevedNaWebp(public_path($cesta));
                $this->line(sprintf('%s: %d kB → %d kB (%s)', $cesta, $puvodni / 1024, filesize($webp) / 1024, basename($webp)));
            } catch (Throwable $e) {
                $this->error($cesta.': '.$e->getMessage());
            }
        }

        $this->comment('Odkazy v šablonách přepiš na .webp.');

        return self::SUCCESS;
    }
}
