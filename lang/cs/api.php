<?php

/* API mobilní aplikace (doplněk Mobilní aplikace, docs/mobilni-api.md). Anglicky v lang/en/api.php. */
return [
    'moc_pokusu' => 'Moc pokusů za sebou – zkuste to prosím za chvíli.',
    'zarizeni' => 'Mobilní aplikace',
    'aktualizace' => 'Tahle verze aplikace už není podporovaná – aktualizujte ji prosím.',
    'prihlaseni' => [
        'nejste_prihlaseni' => 'Nejste přihlášeni – přihlaste se prosím znovu.',
        'nesouhlasi' => 'E-mail nebo heslo nesouhlasí.',
        'socialni_nenastaveno' => 'Přihlášení přes :nazev zatím není nastavené.',
        'socialni_neovereno' => 'Přihlášení přes :nazev se nepodařilo ověřit – zkuste to znovu.',
        'socialni_bez_emailu' => 'Od :nazev nepřišel ověřený e-mail – přihlaste se e-mailem a heslem.',
        'socialni_bez_uctu' => 'Účet s e-mailem :email nemáte. Přihlaste se e-mailem, se kterým účet máte.',
        'vyzva_vyprsela' => 'Přihlášení vypršelo – zadejte znovu e-mail a heslo.',
        'kod_nesouhlasi' => 'Kód nesouhlasí.',
        'jen_passkey' => 'Váš účet má druhý krok jen passkeyem. V aplikaci se přihlásíte s kódem z Authenticatoru – zapněte ho na webu v Zabezpečení.',
        'audit' => ':jmeno se přihlásil(a) v mobilní aplikaci',
    ],
    'ucet' => [
        'spravce_nesmaze' => 'Účet správce se v aplikaci nemaže – smažte ho v administraci.',
        'vyplnte_heslo' => 'Pro smazání účtu vyplňte heslo.',
        'heslo_nesedi' => 'Heslo nesedí.',
        'napiste' => 'Pro potvrzení napište :potvrzeni.',
        'audit_smazani' => ':email smazal(a) svůj účet v mobilní aplikaci',
    ],
    'heslo' => [
        'odeslano' => 'Pokud účet s tímhle e-mailem máte, přijde vám odkaz na nové heslo.',
        'neshoduji' => 'Hesla se neshodují.',
        'kratke' => 'Heslo musí mít aspoň :min znaků.',
        'neplati' => 'Odkaz už neplatí – nechte si poslat nový.',
        'zmeneno' => 'Heslo je změněné – přihlaste se prosím.',
        'mail' => [
            'predmet' => 'Nové heslo – :name',
            'pozdrav' => 'Dobrý den,',
            'uvod' => 'někdo (nejspíš vy) požádal v aplikaci :name o nové heslo.',
            'tlacitko' => 'Nastavit nové heslo',
            'platnost' => '{1} Odkaz platí :pocet hodinu a jen jednou. Pokud jste o nové heslo nežádali, e-mail klidně smažte.|[2,4] Odkaz platí :pocet hodiny a jen jednou. Pokud jste o nové heslo nežádali, e-mail klidně smažte.|[5,*] Odkaz platí :pocet hodin a jen jednou. Pokud jste o nové heslo nežádali, e-mail klidně smažte.',
            'podpis' => 'Tým :name',
        ],
    ],
];
