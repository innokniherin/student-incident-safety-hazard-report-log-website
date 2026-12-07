/* Applies the saved light/dark choice before first paint (loaded in <head>). */
(function () {
    try {
        var t = localStorage.getItem('csl-theme');
        if (t === 'light' || t === 'dark') document.documentElement.setAttribute('data-bs-theme', t);
    } catch (e) { /* storage blocked: keep default dark */ }
})();
