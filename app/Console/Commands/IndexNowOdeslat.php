<?php

namespace App\Console\Commands;

use App\Support\Vyhledavace\IndexNow;
use Illuminate\Console\Command;
use Throwable;

/**
 * Pošle nové a změněné adresy ze sitemapy na IndexNow (App\Support\Vyhledavace\IndexNow).
 * Plánovač ho pouští sám, když je co poslat (po nasazení, po změně obsahu);
 * `--vse` pošle celou sitemapu (portál při předání do produkce a Zkusit znovu).
 */
class IndexNowOdeslat extends Command
{
    protected $signature = 'simren:indexnow {--vse : Poslat celou sitemapu, ne jen změny} {--json : Výstup pro portál}';

    protected $description = 'Pošle nové a změněné adresy webu vyhledávačům přes IndexNow (Bing, Seznam, Yandex)';

    public function handle(): int
    {
        try {
            $vysledek = ['ok' => true, ...IndexNow::odesli((bool) $this->option('vse'))];
        } catch (Throwable $e) {
            $vysledek = ['ok' => false, 'chyba' => $e->getMessage()];
        }

        if ($this->option('json')) {
            $this->line(json_encode($vysledek, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } elseif ($vysledek['ok']) {
            $this->info('Odesláno adres: '.$vysledek['odeslano']);
        } else {
            $this->error($vysledek['chyba']);
        }

        return $vysledek['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
