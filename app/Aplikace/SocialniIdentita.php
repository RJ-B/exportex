<?php

namespace App\Aplikace;

/** Kdo se přihlásil přes Google / Apple – jen údaje z OVĚŘENÉHO tokenu (jméno u Applu z aplikace). */
final class SocialniIdentita
{
    public function __construct(
        public readonly string $poskytovatel,
        public readonly string $id,
        public readonly ?string $email,
        public readonly bool $emailOveren,
        public readonly ?string $jmeno = null,
        public readonly ?string $prijmeni = null,
    ) {}
}
