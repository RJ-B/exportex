<?php

/* Mobile app API (Mobile app add-on, docs/mobilni-api.md). Czech in lang/cs/api.php. */
return [
    'moc_pokusu' => 'Too many attempts in a row – please try again in a moment.',
    'zarizeni' => 'Mobile app',
    'aktualizace' => 'This version of the app is no longer supported – please update it.',
    'prihlaseni' => [
        'nejste_prihlaseni' => 'You are not signed in – please sign in again.',
        'nesouhlasi' => 'The e-mail or password is incorrect.',
        'socialni_nenastaveno' => 'Signing in with :nazev is not set up yet.',
        'socialni_neovereno' => 'Signing in with :nazev could not be verified – please try again.',
        'socialni_bez_emailu' => ':nazev did not provide a verified e-mail – sign in with e-mail and password.',
        'socialni_bez_uctu' => 'There is no account with the e-mail :email. Sign in with the e-mail your account uses.',
        'vyzva_vyprsela' => 'The sign-in has expired – enter your e-mail and password again.',
        'kod_nesouhlasi' => 'The code is incorrect.',
        'jen_passkey' => 'Your account uses only a passkey as the second step. In the app you sign in with a code from an Authenticator – turn it on on the website under Security.',
        'audit' => ':jmeno signed in to the mobile app',
    ],
    'ucet' => [
        'spravce_nesmaze' => 'An administrator account cannot be deleted in the app – delete it in the administration.',
        'vyplnte_heslo' => 'Enter your password to delete the account.',
        'heslo_nesedi' => 'The password is incorrect.',
        'napiste' => 'To confirm, type :potvrzeni.',
        'audit_smazani' => ':email deleted their account in the mobile app',
    ],
    'heslo' => [
        'odeslano' => 'If you have an account with this e-mail, you will receive a link to set a new password.',
        'neshoduji' => 'The passwords do not match.',
        'kratke' => 'The password must have at least :min characters.',
        'neplati' => 'The link is no longer valid – request a new one.',
        'zmeneno' => 'Your password has been changed – please sign in.',
        'mail' => [
            'predmet' => 'New password – :name',
            'pozdrav' => 'Hello,',
            'uvod' => 'someone (probably you) requested a new password in the :name app.',
            'tlacitko' => 'Set a new password',
            'platnost' => '{1} The link is valid for :pocet hour and only once. If you did not request a new password, you can safely delete this e-mail.|[2,*] The link is valid for :pocet hours and only once. If you did not request a new password, you can safely delete this e-mail.',
            'podpis' => 'The :name team',
        ],
    ],
];
