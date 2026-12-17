<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ErrorLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pády a nezachycené chyby mobilní aplikace → tabulka chyb API (error_logs,
 * kánon provozní logy). Odtud je čte portál stejně jako chyby API
 * (`php artisan simren:chyby`, App\Support\ChybyAplikace) a ukáže je
 * v Upozorněních projektu. Crashlytics dál dostává plný záznam; sem jde souhrn,
 * aby o pádu věděl i portál.
 *
 * Rozlišení zdroje: `exception` = „mobil/<platforma>: <typ>", `method` = MOBIL,
 * `url` = obrazovka, ve zprávě verze aplikace, sestavení, zařízení a systém.
 * Otisk (agregace) = platforma + typ + první řádky trasy BEZ čísel řádků
 * a verze – stejná chyba ve dvou verzích je jeden řádek s počtem výskytů.
 *
 * Volat smí i nepřihlášený (pád před přihlášením), proto přísný limit.
 */
class ChybyAplikaceController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'platforma' => ['required', 'in:android,ios'],
            'typ' => ['required', 'string', 'max:150'],
            'zprava' => ['required', 'string', 'max:2000'],
            'trasa' => ['nullable', 'string', 'max:20000'],
            'fatalni' => ['nullable', 'boolean'],
            'verze_aplikace' => ['nullable', 'string', 'max:30'],
            'sestaveni' => ['nullable', 'string', 'max:20'],
            'zarizeni' => ['nullable', 'string', 'max:120'],
            'system' => ['nullable', 'string', 'max:120'],
            'obrazovka' => ['nullable', 'string', 'max:200'],
        ]);

        $trasa = (string) ($data['trasa'] ?? '');
        $radky = array_slice(array_values(array_filter(array_map('trim', explode("\n", $trasa)))), 0, 4);
        $kostra = preg_replace('/:\d+(:\d+)?\)?/', '', implode("\n", $radky));
        $otisk = hash('sha256', 'mobil|'.$data['platforma'].'|'.$data['typ'].'|'.$kostra);

        $kontext = array_filter([
            'verze' => $data['verze_aplikace'] ?? null,
            'sestaveni' => $data['sestaveni'] ?? null,
            'zarizeni' => $data['zarizeni'] ?? null,
            'system' => $data['system'] ?? null,
            'fatalni' => ($data['fatalni'] ?? false) ? 'ano' : null,
        ]);
        $zprava = mb_substr($data['zprava'].($kontext ? ' | '.json_encode($kontext, JSON_UNESCAPED_UNICODE) : ''), 0, 2000);
        [$soubor, $radek] = self::misto($radky[0] ?? '');
        $ted = now();

        $log = ErrorLog::firstOrCreate(['fingerprint' => $otisk], [
            'level' => ($data['fatalni'] ?? false) ? 'critical' : 'error',
            'exception' => mb_substr('mobil/'.$data['platforma'].': '.$data['typ'], 0, 255),
            'message' => $zprava,
            'file' => $soubor,
            'line' => $radek,
            'occurrences' => 0,
            'first_seen_at' => $ted,
            'last_seen_at' => $ted,
        ]);

        $log->increment('occurrences', 1, [
            'last_seen_at' => $ted,
            'message' => $zprava,
            'url' => isset($data['obrazovka']) ? mb_substr($data['obrazovka'], 0, 255) : null,
            'method' => 'MOBIL',
            'user_id' => $request->user('sanctum') instanceof User ? $request->user('sanctum')->id : null,
            'ip' => $request->ip(),
            'trace' => $trasa !== '' ? mb_substr($trasa, 0, 20000) : null,
            'resolved_at' => null,
        ]);

        return response()->noContent();
    }

    /** @return array{0: ?string, 1: ?int} „#0 main (package:x/y.dart:12:5)" → [package:x/y.dart, 12] */
    private static function misto(string $radek): array
    {
        return preg_match('/\(?((?:package|dart|file):[^\s:()]+):(\d+)/', $radek, $m) === 1
            ? [mb_substr($m[1], 0, 255), (int) $m[2]]
            : [null, null];
    }
}
