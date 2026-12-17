/**
 * Boční menu administrace drží místo, kam ho člověk odroloval.
 *
 * Klik na položku načte novou stránku a menu by skočilo nahoru (Filament bez SPA, MoonShine) –
 * při proklikávání sekcí by pořád „jezdilo“. Poloha se pamatuje v sessionStorage (jen v tomto
 * panelu prohlížeče). Bez uložené polohy (první otevření) se aktivní položka jen dorolí,
 * když není vidět – doprostřed, ne na okraj.
 */
(() => {
    const KLIC = 'simren-menu-poloha';
    // Filament (.fi-main-sidebar), MoonShine (.layout-menu).
    const KORENY = '.fi-main-sidebar, .layout-menu';
    const AKTIVNI = '.fi-active, .menu-item._is-active, [aria-current="page"]';

    // Rolovací část menu: první prvek v menu, který se roluje (overflow) a má odkazy.
    const menu = () => {
        const koren = document.querySelector(KORENY);

        return koren ? [koren, ...koren.querySelectorAll('*')].find((el) =>
            /(auto|scroll)/.test(getComputedStyle(el).overflowY) && el.querySelector('a[href]')) ?? null : null;
    };

    const uloz = () => {
        const nav = menu();

        if (nav) {
            try { sessionStorage.setItem(KLIC, String(nav.scrollTop)); } catch (e) {}
        }
    };

    const obnov = () => {
        const nav = menu();

        if (!nav) {
            return;
        }

        let poloha = null;
        try { poloha = sessionStorage.getItem(KLIC); } catch (e) {}

        if (poloha !== null) {
            nav.scrollTop = Number(poloha);

            return;
        }

        const aktivni = nav.querySelector(AKTIVNI);
        const misto = aktivni?.getBoundingClientRect();
        const okno = nav.getBoundingClientRect();

        if (misto && (misto.top < okno.top || misto.bottom > okno.bottom)) {
            aktivni.scrollIntoView({ block: 'center' });
        }
    };

    // Ukládá se při rolování menu (až po obnovení – jinak by se uložila poloha z rozpracovaného
    // vykreslení) a při kliku na odkaz. Odchod ze stránky ne: prohlížeč ho volá i po přerolování nahoru.
    let hlida = null;
    const hlidej = () => {
        const nav = menu();

        if (nav && nav !== hlida) {
            hlida = nav;
            nav.addEventListener('scroll', uloz, { passive: true });
        }
    };
    const start = () => setTimeout(() => { obnov(); hlidej(); }, 0);

    document.addEventListener('click', (e) => { if (e.target.closest(KORENY) && e.target.closest('a[href]')) uloz(); }, true);
    document.addEventListener('livewire:navigate', uloz);
    document.addEventListener('livewire:navigated', () => { hlida = null; start(); });
    // Menu se dokresluje (Alpine sbaluje skupiny, písmo) – poloha se nastaví hned a znovu po načtení
    // stránky; teprve pak se začne hlídat rolování.
    obnov();
    if (document.readyState === 'complete') {
        start();
    } else {
        addEventListener('load', start, { once: true });
    }
})();
