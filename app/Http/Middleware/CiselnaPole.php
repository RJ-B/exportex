<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Číselná pole bez šipek a bez změny hodnoty kolečkem myši na celém webu
 * i v administraci: do každé HTML stránky vloží před </head>
 * public/css/cisla.css a public/js/cisla.js. Jeden middleware místo
 * odkazu v každém rozložení (web, panely, samostatné stránky s vlastním <head>).
 */
class CiselnaPole
{
    public function handle(Request $request, Closure $next): Response
    {
        $odpoved = $next($request);

        if ($odpoved instanceof BinaryFileResponse || $odpoved instanceof StreamedResponse
            || ! str_contains((string) $odpoved->headers->get('Content-Type'), 'text/html')) {
            return $odpoved;
        }

        $obsah = $odpoved->getContent();

        if (! is_string($obsah) || ($konec = stripos($obsah, '</head>')) === false || str_contains($obsah, 'css/cisla.css')) {
            return $odpoved;
        }

        $odpoved->setContent(substr_replace($obsah, self::html(), $konec, 0));

        return $odpoved;
    }

    public static function html(): string
    {
        return '<link rel="stylesheet" href="'.asset('css/cisla.css').'?v='.@filemtime(public_path('css/cisla.css')).'">'
            .'<script src="'.asset('js/cisla.js').'?v='.@filemtime(public_path('js/cisla.js')).'" defer></script>';
    }
}
