/* ================================================================
   RBT — LOADING SCREEN JS  v5
   Bus tracks progress · scroll lock · 2–3s feel
   ================================================================ */
(function () {
    'use strict';

    var splash   = document.getElementById('rbt-splash');
    var barFill  = document.getElementById('rbt-bar-fill');
    var barTrack = document.getElementById('rbt-bar-track');
    var busEl    = document.getElementById('rbt-bus');
    var pctEl    = document.getElementById('rbt-percent');

    /* ── Skip if already seen this session ── */
    if (sessionStorage.getItem('rbt_splash_done') === '1') {
        if (splash) splash.style.display = 'none';
        return;
    }
    if (!splash) return;

    /* ── Lock scroll ── */
    document.body.classList.add('rbt-loading');

    /* ================================================================
       PROGRESS + BUS POSITION
       Bus left = calc(progress% - busHalfWidth)
       so the bus center sits exactly at the fill tip.
       ================================================================ */
    var progress  = 0;
    var target    = 0;
    var pageReady = false;
    var BUS_W     = 48; /* px — matches SVG width */

    function advance() {
        if (pageReady) {
            target = 100;
        } else {
            if (target < 72) {
                target += Math.random() * 4.0 + 2.0;
            } else if (target < 88) {
                target += Math.random() * 0.9 + 0.2;
            }
            target = Math.min(target, 88);
        }

        progress += (target - progress) * 0.13;
        progress  = Math.min(progress, 100);

        var pct = Math.round(progress);

        /* Update bar fill */
        if (barFill) barFill.style.width = progress.toFixed(1) + '%';

        /* Update bus position — center of bus = fill tip */
        if (busEl && barTrack) {
            var trackW  = barTrack.offsetWidth;
            var busLeft = (progress / 100) * trackW - BUS_W / 2;
            /* Clamp so bus never goes outside track bounds */
            busLeft = Math.max(-BUS_W / 2, Math.min(busLeft, trackW - BUS_W / 2));
            busEl.style.left = busLeft.toFixed(1) + 'px';
        }

        /* Update percentage text */
        if (pctEl) pctEl.textContent = pct + '%';

        /* Update aria */
        if (barTrack) barTrack.setAttribute('aria-valuenow', pct);

        if (progress < 99.5) requestAnimationFrame(advance);
    }
    requestAnimationFrame(advance);

    /* ================================================================
       HIDE SPLASH
       ================================================================ */
    function hideSplash() {
        pageReady = true;

        setTimeout(function () {
            if (splash) splash.classList.add('rbt-hide');
            document.body.classList.remove('rbt-loading');
            sessionStorage.setItem('rbt_splash_done', '1');

            setTimeout(function () {
                if (splash) splash.style.display = 'none';
            }, 520);
        }, 360);
    }

    if (document.readyState === 'complete') {
        hideSplash();
    } else {
        window.addEventListener('load', hideSplash);
    }

})();
