/*
 * Kolečko myši nad zaměřeným číselným polem nemění hodnotu (prohlížeč by ji
 * jinak potichu přičítal/odečítal při rolování stránkou). Pole ztratí zaměření
 * a stránka se odroluje jako všude jinde. Vzhled bez šipek: public/css/cisla.css.
 */
(function () {
    if (window.__simrenCisla) {
        return;
    }
    window.__simrenCisla = true;

    document.addEventListener('wheel', function (udalost) {
        var pole = udalost.target;

        if (pole instanceof HTMLInputElement && pole.type === 'number' && pole === document.activeElement) {
            pole.blur();
        }
    }, { passive: true });
})();
