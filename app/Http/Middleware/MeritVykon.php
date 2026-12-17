<?php

namespace App\Http\Middleware;

use App\Support\Vykon\MereniVykonu;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Měření výkonu požadavku pro portál (MereniVykonu) – zápis až po odeslání odpovědi. */
class MeritVykon
{
    public function __construct(private MereniVykonu $mereni) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->mereni->zacni($request);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->mereni->zapis($request, $response);
    }
}
