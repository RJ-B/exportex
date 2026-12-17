<?php

namespace App\Http\Controllers\Api;

use App\Aplikace\UzivatelApi;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Účet přihlášeného v mobilní aplikaci. Smazání účtu z aplikace vyžaduje App Store i Google Play:
 * s heslem znovu, u účtu bez hesla napsaným slovem SMAZAT. Správce (admin, superadmin) se z aplikace
 * nesmaže – odřízl by administraci.
 */
class UcetController extends Controller
{
    public const POTVRZENI = 'SMAZAT';

    public function ja(Request $request): JsonResponse
    {
        return response()->json(['uzivatel' => UzivatelApi::z($request->user())]);
    }

    public function smazat(Request $request): Response|JsonResponse
    {
        $user = $request->user();

        if ($user->jeSpravce()) {
            return response()->json(['message' => __('api.ucet.spravce_nesmaze')], 403);
        }

        if (filled($user->password)) {
            $data = $request->validate(['heslo' => ['required', 'string', 'max:500']], ['heslo.required' => __('api.ucet.vyplnte_heslo')]);

            if (! Hash::check($data['heslo'], $user->password)) {
                throw ValidationException::withMessages(['heslo' => __('api.ucet.heslo_nesedi')]);
            }
        } else {
            $data = $request->validate(['potvrzeni' => ['required', 'string', 'max:20']], ['potvrzeni.required' => __('api.ucet.napiste', ['potvrzeni' => self::POTVRZENI])]);

            if (mb_strtoupper(trim($data['potvrzeni'])) !== self::POTVRZENI) {
                throw ValidationException::withMessages(['potvrzeni' => __('api.ucet.napiste', ['potvrzeni' => self::POTVRZENI])]);
            }
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->zarizeniAplikace()->delete();
            $user->delete();
        });
        AuditLogger::record('aplikace.smazani_uctu', null, __('api.ucet.audit_smazani', ['email' => $user->email]));

        return response()->noContent();
    }
}
