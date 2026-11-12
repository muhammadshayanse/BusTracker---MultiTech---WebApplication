<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/session.php';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? $pageTitle . ' - ' . APP_NAME : APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
<?php
    $isSplashPage = (basename($_SERVER['PHP_SELF']) === 'index.php');
?>
    <?php if ($isSplashPage): ?>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/loading.css">
    <?php endif; ?>
    <?php if (isset($extraCSS)) echo $extraCSS; ?>
</head>
<body>
<script>
(function(){
    if(localStorage.getItem('rbt-theme')==='dark') document.body.classList.add('dark-theme');
})();
</script>

<?php if ($isSplashPage): ?>
<div id="rbt-splash" role="status" aria-label="Loading Red Bus Tracker">

    <!-- Background: soft glow + floating elements -->
    <div id="rbt-bg-gradient"></div>

    <!-- Floating background dots (CSS animated) -->
    <div class="rbt-fdot" style="width:6px;height:6px;top:14%;left:11%"></div>
    <div class="rbt-fdot" style="width:4px;height:4px;top:22%;left:78%"></div>
    <div class="rbt-fdot" style="width:5px;height:5px;top:68%;left:18%"></div>
    <div class="rbt-fdot" style="width:3px;height:3px;top:75%;left:82%"></div>
    <div class="rbt-fdot" style="width:4px;height:4px;top:38%;left:6%"></div>
    <div class="rbt-fdot" style="width:5px;height:5px;top:55%;left:91%"></div>
    <div class="rbt-fdot" style="width:3px;height:3px;top:82%;left:44%"></div>
    <div class="rbt-fdot" style="width:6px;height:6px;top:10%;left:55%"></div>

    <!-- Floating outline circles -->
    <div class="rbt-fcircle" style="width:48px;height:48px;top:18%;left:8%;animation-delay:-1.2s"></div>
    <div class="rbt-fcircle" style="width:32px;height:32px;top:62%;left:85%;animation-delay:-2.8s"></div>
    <div class="rbt-fcircle" style="width:24px;height:24px;top:30%;left:88%;animation-delay:-0.5s"></div>
    <div class="rbt-fcircle" style="width:40px;height:40px;top:72%;left:10%;animation-delay:-3.5s"></div>
    <div class="rbt-fcircle" style="width:20px;height:20px;top:8%;left:32%;animation-delay:-1.8s"></div>

    <!-- Center composition -->
    <div id="rbt-center">

        <!-- Soft glow behind logo -->
        <div id="rbt-logo-glow"></div>

        <!-- Logo -->
        <div id="rbt-logo-wrap">
            <div id="rbt-logo-rbt">RBT</div>
            <div id="rbt-logo-sub">RED BUS TRACKER</div>
        </div>

    </div><!-- /center -->

    <!-- Loading text + dots + progress -->
    <div id="rbt-status-wrap">

        <!-- "Loading..." -->
        <div id="rbt-loading-text">Loading</div>

        <!-- Three bouncing dots -->
        <div id="rbt-dot-row">
            <span class="rbt-dot"></span>
            <span class="rbt-dot"></span>
            <span class="rbt-dot"></span>
        </div>

        <!-- Progress bar with bus on top -->
        <div id="rbt-bar-wrap">
            <!-- Bus rides on top of the bar -->
            <div id="rbt-bus" aria-hidden="true">
                <!-- Motion blur trail -->
                <div id="rbt-bus-blur"></div>
                <!-- Bus SVG -->
                <svg id="rbt-bus-svg" viewBox="0 0 48 28" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <!-- Body -->
                    <rect x="1" y="4" width="44" height="18" rx="4" fill="#E53935"/>
                    <!-- Windshield -->
                    <rect x="34" y="6" width="9" height="10" rx="2" fill="#FFCDD2" opacity="0.9"/>
                    <!-- Windows -->
                    <rect x="4"  y="6" width="7" height="7" rx="1.5" fill="#FFCDD2" opacity="0.9"/>
                    <rect x="13" y="6" width="7" height="7" rx="1.5" fill="#FFCDD2" opacity="0.9"/>
                    <rect x="22" y="6" width="7" height="7" rx="1.5" fill="#FFCDD2" opacity="0.9"/>
                    <!-- Door line -->
                    <rect x="4" y="14" width="7" height="8" rx="1" fill="#C62828" opacity="0.5"/>
                    <!-- Undercarriage -->
                    <rect x="3" y="20" width="40" height="3" rx="1" fill="#C62828"/>
                    <!-- Wheels -->
                    <circle cx="10" cy="24" r="4" fill="#1F2937"/>
                    <circle cx="10" cy="24" r="2" fill="#9CA3AF"/>
                    <circle cx="36" cy="24" r="4" fill="#1F2937"/>
                    <circle cx="36" cy="24" r="2" fill="#9CA3AF"/>
                    <!-- Headlight -->
                    <circle cx="44" cy="13" r="2" fill="#FFF9C4" opacity="0.95"/>
                </svg>
            </div>

            <!-- Track + fill -->
            <div id="rbt-bar-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <div id="rbt-bar-fill"></div>
            </div>
        </div>

        <!-- Percentage -->
        <div id="rbt-percent">0%</div>

    </div><!-- /status-wrap -->

    <!-- Version -->
    <div id="rbt-version">v1.0 &middot; RBT</div>

</div><!-- /rbt-splash -->
<?php endif; ?>

    <!-- ── Particles (non-splash pages) ── -->
<?php if (!$isSplashPage): ?>
<div id="particles-bg"></div>
<?php endif; ?>

<?php if ($isSplashPage): ?>
<script>
/* Inline: run loading.js after DOM is parsed */
document.addEventListener('DOMContentLoaded', function() {
    var s = document.createElement('script');
    s.src = '<?= APP_URL ?>/assets/js/loading.js';
    document.body.appendChild(s);
});
</script>
<?php endif; ?>

<!-- ══════════════════════════════════════
     TOP HEADER — Centered Branding
     ══════════════════════════════════════ -->
<div id="siteHeader">
    <div id="siteHeaderInner">
        <a href="<?= APP_URL ?>/index.php" id="headerBrand">

            <!-- RBT Mark -->
            <div id="rbtMark" aria-label="RBT">
                <svg id="rbtSvg" xmlns="http://www.w3.org/2000/svg"
                     viewBox="0 0 110 52" width="136" height="64"
                     aria-hidden="true" focusable="false">

                    <!-- Slant speed-line behind letters -->
                    <polygon points="4,48 8,4 14,4 10,48"
                             fill="#EF4444" opacity="0.18"/>

                    <!-- R -->
                    <text x="2" y="44"
                          font-family="'Inter','Segoe UI',system-ui,sans-serif"
                          font-size="46" font-weight="900"
                          font-style="italic"
                          fill="#EF4444"
                          letter-spacing="-2">R</text>

                    <!-- BT -->
                    <text x="34" y="44"
                          font-family="'Inter','Segoe UI',system-ui,sans-serif"
                          font-size="42" font-weight="900"
                          font-style="italic"
                          class="rbt-bt-fill"
                          letter-spacing="-2">BT</text>

                    <!-- Red accent underline -->
                    <rect id="rbtBar" x="2" y="48" width="106" height="3" rx="1.5"
                          fill="url(#rbtBarGrad)"/>

                    <!-- Gradient def for bar -->
                    <defs>
                        <linearGradient id="rbtBarGrad" x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0%"   stop-color="#EF4444"/>
                            <stop offset="65%"  stop-color="#FF6B3D"/>
                            <stop offset="100%" stop-color="#EF4444" stop-opacity="0"/>
                        </linearGradient>
                    </defs>
                </svg>
            </div>

            <!-- Divider -->
            <div id="headerDivider"></div>

            <!-- Text -->
            <div id="headerText">
                <div id="headerTitle"><span id="hTitleDark">Red Bus</span> <span id="hTitleRed">Tracker</span></div>
                <div id="headerSubtitle">Smart City Transport System</div>
            </div>

        </a>
    </div>
</div>

<style>
/* ══ HEADER CSS VARIABLES ══ */
:root {
    --h-primary: #EF4444;
    --h-hover:   #FF6B3D;
    --h-glow:    rgba(239,68,68,0.2);
    --h-bg:      #FFFFFF;
    --h-border:  #E5E7EB;
    --h-text:    #0F172A;
    --h-muted:   #64748B;
    --h-bg2:     #F8FAFC;
}
body.dark-theme {
    --h-bg:     #0D0D0D;
    --h-border: rgba(255,255,255,0.08);
    --h-text:   #F1F5F9;
    --h-muted:  #94A3B8;
    --h-bg2:    #141414;
}

/* ══ LOADING SCREEN ══ */
#loading-screen { background: var(--h-bg); }
.loader-rbt-icon {
    width: 60px; height: 60px;
    background: linear-gradient(135deg, var(--h-primary), var(--h-hover));
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.3rem; font-weight: 900;
    color: #fff; letter-spacing: 1px;
    margin: 0 auto 14px;
    box-shadow: 0 8px 28px var(--h-glow);
}
.loader-logo h1 { color: var(--h-text); }
.loader-logo h1 span { color: var(--h-primary); }
.loader-bar { background: var(--h-border); }
.loader-bar::after { background: var(--h-primary); }

/* ══ PARTICLES ══ */
.particle { background: var(--h-primary) !important; opacity: 0.1; }

/* ══ SCROLLBAR ══ */
::-webkit-scrollbar-track { background: var(--h-bg2); }
::-webkit-scrollbar-thumb { background: var(--h-primary); }

/* ══ TOP HEADER ══ */
#siteHeader {
    background: var(--h-bg);
    border-bottom: 1px solid var(--h-border);
    padding: 18px 24px;
    position: relative;
    z-index: 10;
    box-shadow: 0 1px 8px rgba(0,0,0,0.05);
    transition: background .3s ease, border-color .3s ease, box-shadow .3s ease;
}
/* Subtle red gradient line at the very bottom */
#siteHeader::after {
    content: '';
    position: absolute;
    bottom: 0; left: 50%; transform: translateX(-50%);
    width: 260px; height: 1px;
    background: linear-gradient(90deg, transparent, #EF4444 40%, #FF6B3D 60%, transparent);
    opacity: 0.6;
}
body.dark-theme #siteHeader {
    background: #0D0D0D;
    border-bottom-color: rgba(255,255,255,0.07);
    box-shadow: 0 1px 16px rgba(0,0,0,0.5);
}

#siteHeaderInner {
    display: flex;
    justify-content: center;
    align-items: center;
    max-width: 1320px;
    margin: 0 auto;
}

/* ── Brand link wrapper ── */
#headerBrand {
    display: inline-flex;
    align-items: center;
    gap: 14px;
    text-decoration: none;
}

/* ══ RBT MARK ══ */
#rbtMark {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    animation: rbtGlow 5s ease-in-out infinite;
    will-change: filter;
}

#rbtSvg {
    display: block;
    overflow: visible;   /* let glow bleed outside viewBox */
}

/* BT fill — dark in light mode, white in dark mode */
.rbt-bt-fill          { fill: #0F172A; transition: fill .3s ease; }
body.dark-theme .rbt-bt-fill { fill: #F1F5F9; }

/* Bar breath */
#rbtBar {
    animation: rbtBarBreath 5s ease-in-out infinite;
    transform-origin: left center;
}

@keyframes rbtGlow {
    0%,100% { filter: drop-shadow(0 0 0px  rgba(239,68,68,0   )); }
    50%      { filter: drop-shadow(0 0 10px rgba(239,68,68,0.38)); }
}
@keyframes rbtBarBreath {
    0%,100% { opacity: 0.55; transform: scaleX(0.8); }
    50%      { opacity: 1;    transform: scaleX(1);   }
}

/* Hover — sharper glow, pause pulse */
#headerBrand:hover #rbtMark {
    filter: drop-shadow(0 0 12px rgba(239,68,68,0.52));
    animation-play-state: paused;
}
#headerBrand:hover #rbtBar {
    opacity: 1;
    transform: scaleX(1);
    transition: opacity .2s, transform .2s;
}

/* ── Vertical divider ── */
#headerDivider {
    width: 1px;
    height: 54px;
    background: linear-gradient(180deg, transparent, var(--h-border) 30%, var(--h-border) 70%, transparent);
    flex-shrink: 0;
    transition: background .3s ease;
}

/* ── Text block ── */
#headerText {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

#headerTitle {
    font-family: 'Inter', 'Segoe UI', system-ui, sans-serif;
    font-size: 2rem;
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.3px;
    white-space: nowrap;
}

#hTitleDark {
    color: var(--h-text);
    transition: color .3s ease;
}

#hTitleRed {
    color: #EF4444;
}

#headerSubtitle {
    font-family: 'Inter', 'Segoe UI', system-ui, sans-serif;
    font-size: 0.66rem;
    font-weight: 500;
    letter-spacing: 2.8px;
    text-transform: uppercase;
    color: var(--h-muted);
    transition: color .3s ease;
    white-space: nowrap;
}

/* ── prefers-reduced-motion ── */
@media (prefers-reduced-motion: reduce) {
    #rbtMark, #rbtBar { animation: none; }
}

/* ── Mobile ── */
@media (max-width: 576px) {
    #siteHeader { padding: 14px 16px; }
    #rbtSvg         { width: 96px; height: 46px; }
    #headerTitle    { font-size: 1.4rem; }
    #headerSubtitle { font-size: 0.55rem; letter-spacing: 1.8px; }
    #headerDivider  { height: 38px; }
}
@media (max-width: 380px) {
    #headerDivider { display: none; }
    #headerBrand   { gap: 10px; }
}
</style>
