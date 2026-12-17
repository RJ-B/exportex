<?php

namespace App\Console\Commands;

use App\Support\Vykon\VykonAplikace;
use Illuminate\Console\Command;

/**
 * Výkon aplikace pro portál Sim&Ren (`portal-deploy <projekt> vykon`).
 *
 *   simren:vykon --json [--dni=7]
 *
 * Bez --json vypíše nejpomalejší trasy a dotazy čitelně pro člověka na serveru.
 */
class Vykon extends Command
{
    protected $signature = 'simren:vykon
        {--json : Výstup pro portál}
        {--dni=7 : Za kolik dní (1–90)}';

    protected $description = 'Výkon aplikace pro portál Sim&Ren – doba odpovědi po trasách (p50/p95), dotazy, N+1 a pomalé dotazy';

    public function handle(): int
    {
        $vypis = VykonAplikace::vypis((int) $this->option('dni'));

        if ($this->option('json')) {
            $this->line(json_encode($vypis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));

            return $vypis['ok'] ? self::SUCCESS : self::FAILURE;
        }

        if (! $vypis['ok']) {
            $this->error($vypis['chyba']);

            return self::FAILURE;
        }

        $c = $vypis['celkem'];
        $this->info(sprintf('Za %d dní: %d požadavků, p50 %d ms, p95 %d ms, %.1f dotazů na požadavek', $vypis['dni'], $c['pocet'], $c['p50_ms'], $c['p95_ms'], $c['dotazy_prumer']));

        $this->table(['Trasa', 'Počet', 'p50', 'p95', 'Max', 'Dotazy', 'N+1'], collect($vypis['trasy'])->take(20)->map(fn (array $t) => [
            $t['trasa'], $t['pocet'], $t['p50_ms'], $t['p95_ms'], $t['max_ms'], $t['dotazy_prumer'], $t['opakovane'],
        ])->all());

        foreach ($vypis['dotazy'] as $d) {
            $this->line(sprintf('%-9s %5s  %s  %s', $d['druh'], $d['druh'] === 'pomaly' ? $d['max_ms'].' ms' : $d['max_opakovani'].'×', $d['misto'] ?? '?', mb_substr($d['sql'], 0, 120)));
        }

        return self::SUCCESS;
    }
}
