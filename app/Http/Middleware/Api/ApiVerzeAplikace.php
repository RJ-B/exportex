<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nejstarší podporovaný build aplikace (hlavička X-App-Build, 1.0.4 (1) = 1000401; bez ní 0):
 * starší než `aplikace.min_build` dostane 426 a aplikace ukáže povinnou aktualizaci.
 * Stejný kontrakt jako simren-api-starter (VerzeAplikace).
 */
class ApiVerzeAplikace
{
    public const HLAVICKA = 'X-App-Build';

    public function handle(Request $request, Closure $next): Response
    {
        $build = max(0, (int) $request->header(self::HLAVICKA, '0'));
        $min = (int) config('aplikace.min_build', 0);

        if ($build < $min) {
            $platforma = strtolower((string) $request->header('X-Aplikace-Platforma'));

            return response()->json([
                'message' => __('api.aktualizace'),
                'kod' => 'aktualizace',
                'aktualizace' => 'povinna',
                'min_build' => $min,
                'odkaz' => config("aplikace.platformy.$platforma.odkaz"),
            ], 426);
        }

        return $next($request);
    }
}
