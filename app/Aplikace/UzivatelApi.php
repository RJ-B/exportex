<?php

namespace App\Aplikace;

use App\Models\User;

/** Uživatel tak, jak ho vidí mobilní aplikace – stejný tvar jako simren-api-starter, žádné interní údaje. */
class UzivatelApi
{
    /**
     * `ma_heslo` = false u účtu bez hesla (jen Google / Apple): smazání účtu pak aplikace potvrzuje
     * slovem. `tester` = superadmin nebo účet pro kontrolu obchodu – aplikace ho označí v Analytics.
     *
     * @return array{id: int, jmeno: ?string, prijmeni: ?string, email: string, ma_heslo: bool, fotka: null, tester: bool}
     */
    public static function z(User $user): array
    {
        return [
            'id' => $user->id,
            'jmeno' => $user->jmeno,
            'prijmeni' => $user->prijmeni,
            'email' => $user->email,
            'ma_heslo' => filled($user->password),
            'fotka' => null,
            'tester' => $user->jeSuperadmin() || $user->jeRecenzent(),
        ];
    }
}
