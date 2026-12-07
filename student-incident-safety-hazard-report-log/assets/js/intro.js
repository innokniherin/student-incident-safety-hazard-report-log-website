/* Login intro: the "student. safety. hazard." scramble-decode word animation, then the animated system title, then the curtain lifts
   on the login card. Plays once per browser tab (login.php?intro=1 replays it). Skip button / Esc / Enter skips it. */
(function () {
    'use strict';
    var root = document.documentElement;
    var intro = document.getElementById('intro');
    if (!intro || root.classList.contains('no-intro')) return;

    var wordEl = document.getElementById('introWord');
    var skip = document.getElementById('introSkip');
    var phase = 'words', timers = [], finished = false;
    var WORDS = ['student.', 'safety.', 'hazard.'];
    var GLYPHS = 'ABCDEFGHJKLMNPQRSTUVWXYZ0123456789#%&@?';
    function later(fn, ms) { var t = setTimeout(fn, ms); timers.push(t); return t; }

    function showTitle() {
        if (phase !== 'words') return;
        phase = 'title';
        intro.classList.add('show-title');
        later(exit, 4300);                       // let the title breathe, then lift the curtain
    }

    function exit() {
        if (finished) return;
        finished = true;
        timers.forEach(clearTimeout);
        try { sessionStorage.setItem('csl-intro', '1'); } catch (e) {}
        intro.classList.add('leaving');
        root.classList.remove('intro-active');   // the login card eases in as the curtain rises
        later(function () {
            intro.remove();
            var f = document.getElementById('email'); if (f) f.focus({ preventScroll: true });
        }, 1100);
    }

    /* Scramble -> Decode: every letter flickers through random glyphs (green) and locks in (white), left to right. */
    function decode(word, next) {
        var n = word.length, t0 = Date.now(), lock = [], i;
        for (i = 0; i < n; i++) lock.push(260 + i * 85 + Math.random() * 120);
        wordEl.classList.remove('out', 'done');
        var iv = setInterval(function () {
            if (phase !== 'words' || finished) { clearInterval(iv); return; }
            var dt = Date.now() - t0, html = '', allDone = true;
            for (var k = 0; k < n; k++) {
                var ch = word.charAt(k);
                if (dt >= lock[k] || ch === '.') html += ch;
                else { allDone = false; html += '<span class="sc">' + GLYPHS.charAt(Math.floor(Math.random() * GLYPHS.length)) + '</span>'; }
            }
            wordEl.innerHTML = html;
            if (allDone) {
                clearInterval(iv);
                wordEl.classList.add('done');
                later(function () { wordEl.classList.add('out'); later(next, 300); }, 900);
            }
        }, 45);
        timers.push(iv);
    }

    if (wordEl) {
        wordEl.setAttribute('data-ready', '1');
        var idx = 0;
        (function step() { if (idx >= WORDS.length) { showTitle(); return; } decode(WORDS[idx++], step); })();
    } else {
        showTitle();
    }

    if (skip) skip.addEventListener('click', exit);
    document.addEventListener('keydown', function (ev) {
        if (!finished && (ev.key === 'Escape' || ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); exit(); }
    });
})();
