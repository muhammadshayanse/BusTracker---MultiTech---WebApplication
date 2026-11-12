<?php
$currentPage = basename($_SERVER['PHP_SELF']);

// Today's active alerts
$_navAlerts = [];
try {
    $_navAlerts = $pdo->query(
        "SELECT * FROM bus_alerts WHERE is_active=1 AND alert_date=CURDATE() ORDER BY id DESC"
    )->fetchAll();
} catch (Exception $e) { $_navAlerts = []; }

// Sync avatar from DB if session missing it
if (isLoggedIn() && !isset($_SESSION['user_avatar'])) {
    try {
        $row = $pdo->prepare("SELECT avatar FROM users WHERE id=?");
        $row->execute([$_SESSION['user_id']]);
        $_SESSION['user_avatar'] = $row->fetchColumn();
    } catch (Exception $e) {}
}

$navLinks = [
    'index.php'    => ['Home',         'گھر',           'bi bi-house-fill'],
    'routes.php'   => ['Routes',       'راستے',         'bi bi-signpost-2-fill'],
    'tracking.php' => ['Live Tracking','لائیو ٹریکنگ', 'bi bi-geo-alt-fill'],
    'booking.php'  => ['Book Ticket',  'ٹکٹ بک کریں',  'bi bi-ticket-perforated-fill'],
    'services.php' => ['Services',     'خدمات',         'bi bi-stars'],
    'about.php'    => ['About',        'ہمارے بارے',    'bi bi-people-fill'],
    'contact.php'  => ['Contact',      'رابطہ',         'bi bi-envelope-fill'],
];
?>
<!-- Google Fonts for luxury feel -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<!-- Urdu font -->
<link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">

<nav id="mainNav">
    <!-- Top accent line -->
    <div id="navAccent"></div>

    <div id="navInner">
        <!-- LOGO -->
        <a href="<?= APP_URL ?>/" id="navLogo">
            <div id="navLogoImgWrap">
                <img id="navBusSvg"
                     src="<?= APP_URL ?>/assets/icons/krb-bus-clean.png"
                     alt="KarachiRedBus"
                     width="70" height="40"
                     style="display:block;object-fit:contain;"
                     loading="eager">
            </div>
            <div id="navLogoText">
                <span id="navBrand">KarachiRedBus</span>
                <span id="navTagline" class="nl-en">Premium Transit</span>
                <span id="navTagline" class="nl-ur" style="display:none">پریمیم ٹرانزٹ</span>
            </div>
        </a>

        <!-- CENTER MENU -->
        <ul id="navMenu">
            <?php foreach ($navLinks as $file => [$en, $ur, $icon]): ?>
            <li>
                <a href="<?= APP_URL ?>/<?= $file ?>" class="nav-link-item<?= $currentPage===$file?' active':'' ?>">
                    <i class="<?= $icon ?>"></i>
                    <span class="nl-en"><?= $en ?></span>
                    <span class="nl-ur"><?= $ur ?></span>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>

        <!-- RIGHT ACTIONS -->
        <div id="navActions">
            <?php if (isLoggedIn()): ?>
            <a href="<?= APP_URL ?>/profile.php" class="nav-user-pill">
                <div class="nav-avatar-ring">
                    <?php $navAvatarUrl = getUserAvatarUrl($_SESSION['user_avatar'] ?? null); ?>
                    <?php if ($navAvatarUrl): ?>
                        <img src="<?= htmlspecialchars($navAvatarUrl) ?>"
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                             style="width:100%;height:100%;border-radius:50%;object-fit:cover;display:block">
                        <div class="nav-avatar" style="display:none"><?= strtoupper(substr($_SESSION['user_name'],0,1)) ?></div>
                    <?php else: ?>
                        <div class="nav-avatar"><?= strtoupper(substr($_SESSION['user_name'],0,1)) ?></div>
                    <?php endif; ?>
                </div>
                <span class="nl-en"><?= htmlspecialchars(explode(' ',$_SESSION['user_name'])[0]) ?></span>
                <span class="nl-ur"><?= htmlspecialchars(explode(' ',$_SESSION['user_name'])[0]) ?></span>
            </a>
            <a href="<?= APP_URL ?>/logout.php" class="nav-icon-btn" title="Logout">
                <i class="bi bi-box-arrow-right"></i>
            </a>
            <?php else: ?>
            <a href="<?= APP_URL ?>/login.php" class="nav-ghost-btn">
                <i class="bi bi-person"></i>
                <span class="nl-en">Login</span>
                <span class="nl-ur">لاگ ان</span>
            </a>
            <a href="<?= APP_URL ?>/register.php" class="nav-ghost-btn">
                <i class="bi bi-person-plus"></i>
                <span class="nl-en">Register</span>
                <span class="nl-ur">رجسٹر</span>
            </a>
            <?php endif; ?>

            <a href="<?= APP_URL ?>/booking.php" class="nav-cta-btn">
                <i class="bi bi-ticket-perforated-fill"></i>
                <span class="nl-en">Book Now</span>
                <span class="nl-ur">ابھی بک کریں</span>
            </a>

            <!-- Alert Bell -->
            <div class="nav-alert-wrap" id="navAlertWrap">
                <!-- onclick removed: was causing race condition before IIFE ran.
                     Click is now handled exclusively by addEventListener in the script below. -->
                <button class="nav-icon-btn" id="navAlertBtn" title="Today's Alerts" style="position:relative;cursor:pointer;">
                    <i class="bi bi-bell-fill" style="color:<?= count($_navAlerts) ? '#EF4444' : 'inherit' ?>"></i>
                    <?php if (count($_navAlerts)): ?>
                    <span class="nav-alert-badge"><?= count($_navAlerts) ?></span>
                    <?php endif; ?>
                </button>
                <div class="nav-alert-dropdown" id="navAlertDropdown">
                    <div class="nad-header">
                        <i class="bi bi-bell-fill" style="color:#EF4444"></i>
                        <span>Aaj ke Alerts</span>
                        <span class="nad-date"><?= date('d M Y') ?></span>
                    </div>
                    <?php if (empty($_navAlerts)): ?>
                    <div class="nad-empty">✅ Aaj koi alert nahi — sab buses normal chalein gi</div>
                    <?php else: foreach ($_navAlerts as $_a):
                        $_typeIcon = ['cancelled'=>'🚫','special'=>'🎉','delay'=>'⏰','info'=>'ℹ️'][$_a['type']] ?? 'ℹ️';
                        $_typeCls  = ['cancelled'=>'nad-red','special'=>'nad-green','delay'=>'nad-yellow','info'=>'nad-blue'][$_a['type']] ?? 'nad-blue';
                    ?>
                    <div class="nad-item <?= $_typeCls ?>">
                        <div class="nad-icon"><?= $_typeIcon ?></div>
                        <div>
                            <div class="nad-title"><?= htmlspecialchars($_a['title']) ?></div>
                            <div class="nad-msg"><?= htmlspecialchars($_a['message']) ?></div>
                        </div>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>

            <!-- Theme Toggle -->
            <button id="themeToggle" title="Toggle Theme">
                <i class="fas fa-moon" id="themeIcon"></i>
            </button>

            <!-- Language Toggle -->
            <button id="langToggle" title="اردو / English">
                <span id="langFlag">🇵🇰</span>
                <span id="langLabel">اردو</span>
            </button>

            <!-- Hamburger -->
            <button id="navHamburger" aria-label="Menu">
                <span></span><span></span><span></span>
            </button>
        </div>
    </div>

    <!-- Mobile Drawer -->
    <div id="mobileDrawer">
        <div id="drawerHeader">
            <img src="<?= APP_URL ?>/assets/icons/krb-bus-clean.png"
                 alt="KarachiRedBus" width="56" height="32"
                 style="display:block;object-fit:contain;flex-shrink:0;">
            <span style="font-weight:800;color:var(--primary);font-size:.95rem">KarachiRedBus</span>
        </div>
        <?php foreach ($navLinks as $file => [$en, $ur, $icon]): ?>
        <a href="<?= APP_URL ?>/<?= $file ?>" class="nav-drawer-link<?= $currentPage===$file?' active':'' ?>">
            <i class="<?= $icon ?>"></i>
            <span class="nl-en"><?= $en ?></span>
            <span class="nl-ur"><?= $ur ?></span>
        </a>
        <?php endforeach; ?>
        <div class="drawer-divider"></div>
        <div class="drawer-actions">
            <?php if (isLoggedIn()): ?>
            <a href="<?= APP_URL ?>/profile.php" class="nav-ghost-btn"><i class="bi bi-person-circle"></i> <span class="nl-en">Profile</span><span class="nl-ur">پروفائل</span></a>
            <a href="<?= APP_URL ?>/logout.php" class="nav-ghost-btn"><i class="bi bi-box-arrow-right"></i> <span class="nl-en">Logout</span><span class="nl-ur">لاگ آؤٹ</span></a>
            <?php else: ?>
            <a href="<?= APP_URL ?>/login.php" class="nav-ghost-btn"><i class="bi bi-person"></i> <span class="nl-en">Login</span><span class="nl-ur">لاگ ان</span></a>
            <a href="<?= APP_URL ?>/register.php" class="nav-ghost-btn"><i class="bi bi-person-plus"></i> <span class="nl-en">Register</span><span class="nl-ur">رجسٹر</span></a>
            <?php endif; ?>
            <a href="<?= APP_URL ?>/booking.php" class="nav-cta-btn" style="flex:1;justify-content:center">
                <i class="bi bi-ticket-perforated-fill"></i>
                <span class="nl-en">Book Now</span><span class="nl-ur">ابھی بک کریں</span>
            </a>
        </div>
    </div>
</nav>

<style>
/* ═══════════════════════════════════════════
   LUXURY NAVBAR
═══════════════════════════════════════════ */
#mainNav {
    position: sticky; top: 0; z-index: 999;
    background: rgba(255,255,255,0.82);
    backdrop-filter: blur(24px) saturate(180%);
    -webkit-backdrop-filter: blur(24px) saturate(180%);
    border-bottom: 1px solid rgba(239,68,68,0.1);
    transition: background .4s, box-shadow .4s;
    font-family: 'Inter', 'Segoe UI', sans-serif;
    /* CRITICAL: nav itself must not clip the dropdown either */
    overflow: visible;
}
#mainNav.scrolled {
    background: rgba(255,255,255,0.96);
    box-shadow: 0 1px 0 rgba(239,68,68,0.08), 0 8px 32px rgba(0,0,0,0.07);
}
/* Top red accent line */
#navAccent {
    height: 2px;
    background: linear-gradient(90deg, transparent 0%, #EF4444 30%, #FF6B3D 60%, transparent 100%);
    opacity: 0.7;
}

#navInner {
    display: flex; align-items: center; flex-wrap: nowrap;
    max-width: 1380px; margin: 0 auto;
    padding: 0 20px; height: 62px; gap: 8px;
    /* FIX 1: was overflow:hidden — that clipped the dropdown panel
       which renders below the 62px navbar height. Changed to visible. */
    overflow: visible;
}

/* ── Logo ── */
#navLogo {
    display: flex; align-items: center; gap: 9px;
    text-decoration: none; flex-shrink: 0;
    transition: opacity .2s;
}
#navLogo:hover { opacity: .85; }
#navLogoImgWrap {
    width: 70px; height: 40px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0; overflow: hidden;
}
#navBusSvg {
    display: block;
    transition: filter .25s ease, transform .25s ease;
}
#navLogo:hover #navBusSvg {
    filter: drop-shadow(0 0 5px rgba(239,68,68,0.5));
    transform: scale(1.04);
}
body.dark-theme #navBusSvg { filter: brightness(1.08); }
body.dark-theme #navLogo:hover #navBusSvg {
    filter: brightness(1.08) drop-shadow(0 0 5px rgba(239,68,68,0.55));
    transform: scale(1.04);
}
#navLogoText { display: flex; flex-direction: column; line-height: 1; gap: 2px; }
#navBrand {
    font-size: .92rem; font-weight: 800;
    color: var(--text); letter-spacing: -.2px;
    white-space: nowrap;
}
#navTagline {
    font-size: .58rem; color: var(--primary);
    font-weight: 600; letter-spacing: 1px;
    text-transform: uppercase; opacity: .85;
}

/* ── Center Menu ── */
#navMenu {
    display: flex; align-items: center; list-style: none;
    margin: 0; padding: 0; gap: 0; flex: 1 1 0;
    justify-content: center; min-width: 0; flex-wrap: nowrap;
}
#navMenu li { list-style: none; }
.nav-link-item {
    display: inline-flex; align-items: center; gap: 4px;
    color: var(--text-muted); font-size: .78rem; font-weight: 500;
    padding: 6px 7px; text-decoration: none; border-radius: 8px;
    white-space: nowrap; position: relative;
    transition: color .2s, background .2s;
    letter-spacing: .1px;
}
.nav-link-item i { font-size: .75rem; opacity: .8; }
.nav-link-item::after {
    content: ''; position: absolute; bottom: 4px; left: 50%;
    transform: translateX(-50%); width: 0; height: 2px;
    background: linear-gradient(90deg, #EF4444, #FF6B3D);
    border-radius: 2px; transition: width .25s cubic-bezier(.4,0,.2,1);
}
.nav-link-item:hover { color: #EF4444; background: rgba(239,68,68,.06); }
.nav-link-item.active { color: #EF4444; background: rgba(239,68,68,.08); font-weight: 600; }
.nav-link-item:hover::after, .nav-link-item.active::after { width: calc(100% - 24px); }

/* ── Right Actions ── */
#navActions { display: flex; align-items: center; gap: 4px; flex-shrink: 0; flex-wrap: nowrap; overflow: visible; }

/* User pill */
.nav-user-pill {
    display: inline-flex; align-items: center; gap: 8px;
    background: var(--bg-alt); border: 1px solid var(--glass-border);
    border-radius: 50px; padding: 4px 12px 4px 4px;
    text-decoration: none; color: var(--text);
    font-size: .82rem; font-weight: 600;
    transition: all .25s;
}
.nav-user-pill:hover { border-color: #EF4444; box-shadow: 0 0 0 3px rgba(239,68,68,.1); color: var(--text); }
.nav-avatar-ring {
    width: 26px; height: 26px; border-radius: 50%;
    background: linear-gradient(135deg, #EF4444, #FF6B3D);
    padding: 2px;
}
.nav-avatar {
    width: 100%; height: 100%; border-radius: 50%;
    background: linear-gradient(135deg, #EF4444, #FF6B3D);
    display: flex; align-items: center; justify-content: center;
    font-size: .68rem; font-weight: 800; color: #fff;
}

/* Ghost button */
.nav-ghost-btn {
    display: inline-flex; align-items: center; gap: 6px;
    color: var(--text); background: transparent;
    border: 1.5px solid var(--glass-border);
    padding: 6px 14px; border-radius: 8px;
    font-size: .82rem; font-weight: 500;
    text-decoration: none; white-space: nowrap;
    transition: all .25s; font-family: inherit;
    cursor: pointer;
}
.nav-ghost-btn:hover { border-color: #EF4444; color: #EF4444; background: rgba(239,68,68,.05); }

/* Icon button */
.nav-icon-btn {
    display: inline-flex; align-items: center; justify-content: center;
    width: 36px; height: 36px; border-radius: 8px;
    background: var(--bg-alt); border: 1px solid var(--glass-border);
    color: var(--text-muted); text-decoration: none;
    transition: all .25s; font-size: .9rem;
    /* FIX 2: cursor was missing — button looked unclickable */
    cursor: pointer;
}
.nav-icon-btn:hover { background: rgba(239,68,68,.08); color: #EF4444; border-color: rgba(239,68,68,.3); }

/* CTA Book Now */
.nav-cta-btn {
    display: inline-flex; align-items: center; gap: 7px;
    color: #fff; background: linear-gradient(135deg, #EF4444 0%, #FF6B3D 100%);
    border: none; padding: 8px 18px; border-radius: 9px;
    font-size: .83rem; font-weight: 700; text-decoration: none;
    white-space: nowrap; cursor: pointer; font-family: inherit;
    box-shadow: 0 4px 16px rgba(239,68,68,.35);
    transition: all .25s; position: relative; overflow: hidden;
}
.nav-cta-btn::before {
    content: ''; position: absolute; inset: 0;
    background: linear-gradient(135deg, rgba(255,255,255,.15), transparent);
    opacity: 0; transition: opacity .25s;
}
.nav-cta-btn:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(239,68,68,.5); color: #fff; }
.nav-cta-btn:hover::before { opacity: 1; }

/* Language Toggle */
#langToggle {
    display: inline-flex; align-items: center; gap: 4px;
    height: 36px; padding: 0 9px; flex-shrink: 0;
    background: linear-gradient(135deg, rgba(239,68,68,.06), rgba(255,107,61,.06));
    border: 1.5px solid rgba(239,68,68,.2);
    border-radius: 8px; cursor: pointer;
    color: #EF4444; font-size: .78rem; font-weight: 700;
    transition: all .25s; flex-shrink: 0;
    font-family: 'Noto Nastaliq Urdu', serif;
    letter-spacing: .2px;
}
#langToggle:hover { background: #EF4444; color: #fff; border-color: #EF4444; transform: scale(1.04); }
#langFlag { font-size: .9rem; }
#langLabel { font-family: 'Noto Nastaliq Urdu', serif; }
#langToggle.en-mode #langLabel { font-family: 'Inter', sans-serif; font-size: .75rem; }

/* Theme Toggle */
#themeToggle {
    display: inline-flex; align-items: center; justify-content: center;
    width: 36px; height: 36px;
    background: rgba(239,68,68,0.06); border: 1.5px solid rgba(239,68,68,0.2);
    border-radius: 8px; cursor: pointer; color: #EF4444;
    font-size: .95rem; font-weight: 900; transition: all .3s; flex-shrink: 0;
}
#themeToggle:hover { background: rgba(239,68,68,.08); color: #EF4444; border-color: rgba(239,68,68,.3); transform: rotate(22deg) scale(1.1); }
body.dark-theme #themeToggle { background: rgba(255,255,255,0.07); border-color: rgba(255,255,255,0.13); color: #D1D5DB; }

/* Hamburger */
#navHamburger {
    display: none; flex-direction: column; justify-content: center;
    gap: 5px; width: 36px; height: 36px; padding: 8px;
    background: var(--bg-alt); border: 1px solid var(--glass-border);
    border-radius: 8px; cursor: pointer; transition: all .25s;
}
#navHamburger span {
    display: block; height: 2px; border-radius: 2px;
    background: var(--text-muted); transition: all .3s;
}
#navHamburger:hover { border-color: rgba(239,68,68,.3); }
#navHamburger:hover span { background: #EF4444; }
#navHamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
#navHamburger.open span:nth-child(2) { opacity: 0; transform: scaleX(0); }
#navHamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }

/* ── Mobile Drawer ── */
#mobileDrawer {
    display: none; flex-direction: column;
    background: var(--bg); border-top: 1px solid var(--glass-border);
    padding: 8px 0 20px;
    box-shadow: 0 16px 40px rgba(0,0,0,.1);
    max-height: 80vh; overflow-y: auto;
}
#mobileDrawer.open { display: flex; }
#drawerHeader {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 20px 14px; border-bottom: 1px solid var(--glass-border);
    margin-bottom: 6px;
}
.nav-drawer-link {
    display: flex; align-items: center; gap: 12px;
    color: var(--text-muted); font-size: .9rem; font-weight: 500;
    padding: 11px 20px; text-decoration: none;
    border-left: 3px solid transparent; transition: all .2s;
}
.nav-drawer-link i { width: 18px; text-align: center; font-size: .85rem; }
.nav-drawer-link:hover, .nav-drawer-link.active {
    color: #EF4444; background: rgba(239,68,68,.05); border-left-color: #EF4444;
}
.drawer-divider { height: 1px; background: var(--glass-border); margin: 10px 20px; }
.drawer-actions { display: flex; gap: 8px; padding: 4px 20px 0; flex-wrap: wrap; }

/* ── Language visibility ── */
body.urdu-mode .nl-en { display: none !important; }
body.urdu-mode .nl-ur { display: inline !important; }
body:not(.urdu-mode) .nl-ur { display: none !important; }
body:not(.urdu-mode) .nl-en { display: inline !important; }

/* ════════════════════════════════════════
   URDU / RTL MODE  — navbar-only fixes
   English styles are NOT touched here
════════════════════════════════════════ */
body.urdu-mode {
    direction: rtl;
    font-family: 'Noto Nastaliq Urdu', serif !important;
}
/* Urdu font only on text nodes, NOT on icon elements */
body.urdu-mode *:not(i):not(svg):not(path):not(rect):not(circle) {
    font-family: 'Noto Nastaliq Urdu', serif;
}

/* ── Navbar inner: reverse the three columns ── */
body.urdu-mode #navInner {
    direction: rtl;
    /* keep same flex layout, just mirror column order */
}
body.urdu-mode #navLogo  { order: 1; }   /* logo → right  */
body.urdu-mode #navMenu  { order: 2; }   /* menu → center */
body.urdu-mode #navActions { order: 3; } /* actions → left */

/* ── Menu links: RTL row, same height/size as LTR ── */
body.urdu-mode #navMenu {
    flex-direction: row-reverse;
}
body.urdu-mode .nav-link-item {
    flex-direction: row-reverse;
    font-size: .82rem;   /* same as LTR */
    height: 36px;
    align-items: center;
}
/* underline indicator: mirror to right side in RTL */
body.urdu-mode .nav-link-item::after {
    left: auto;
    right: 50%;
    transform: translateX(50%);
}

/* ── Action buttons: reverse order, same sizes ── */
body.urdu-mode #navActions {
    flex-direction: row-reverse;
}
/* Every action button keeps its shared size (36px) — no override needed */
body.urdu-mode #themeToggle,
body.urdu-mode #langToggle {
    display: inline-flex !important; /* visible on ≤991px too */
}
/* Lang button label font: Inter when showing "EN" */
body.urdu-mode #langToggle.en-mode #langLabel {
    font-family: 'Inter', sans-serif !important;
    font-size: .75rem;
}

/* ── Mobile drawer RTL ── */
body.urdu-mode #mobileDrawer { direction: rtl; }
body.urdu-mode .nav-drawer-link {
    flex-direction: row-reverse;
    border-left: none;
    border-right: 3px solid transparent;
    text-align: right;
    padding-right: 20px;
    padding-left: 12px;
}
body.urdu-mode .nav-drawer-link:hover,
body.urdu-mode .nav-drawer-link.active {
    border-right-color: #EF4444;
}
body.urdu-mode .drawer-actions { flex-direction: row-reverse; }
body.urdu-mode #drawerHeader   { flex-direction: row-reverse; }

/* ── Admin sidebar RTL ── */
body.urdu-mode .admin-sidebar {
    left: auto; right: 0;
    border-right: none;
    border-left: 1px solid var(--glass-border);
}
body.urdu-mode .admin-content { margin-left: 0; margin-right: 260px; }
body.urdu-mode .admin-sidebar.collapsed ~ .admin-content { margin-right: 64px; margin-left: 0; }
body.urdu-mode .sidebar-item {
    flex-direction: row-reverse;
    border-left: none;
    border-right: 3px solid transparent;
    text-align: right;
}
body.urdu-mode .sidebar-item:hover,
body.urdu-mode .sidebar-item.active {
    border-right-color: var(--primary);
    border-left: none;
}


body.dark-theme #mainNav {
    background: rgba(13,13,13,0.88);
    border-bottom-color: rgba(255,255,255,0.06);
}
body.dark-theme #mainNav.scrolled { background: rgba(13,13,13,0.97); }
body.dark-theme #navAccent { opacity: .5; }

/* ══════════════════════════════════════════
   ALERT BELL — all fixes consolidated here
══════════════════════════════════════════ */

/* FIX 3: overflow:visible so the dropdown escapes the wrapper */
.nav-alert-wrap {
    position: relative;
    overflow: visible;
}

.nav-alert-badge {
    position: absolute; top: -4px; right: -4px;
    background: #EF4444; color: #fff;
    font-size: .58rem; font-weight: 800;
    width: 16px; height: 16px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    border: 2px solid var(--bg, #fff);
    pointer-events: none; /* badge must not intercept clicks on the button */
    animation: badgePop .3s cubic-bezier(.4,0,.2,1);
    z-index: 1;
}
@keyframes badgePop { from{transform:scale(0)} to{transform:scale(1)} }

/* FIX 4: replaced display:none/block toggle with visibility+opacity+transform
   so the CSS animation actually plays. display:none kills animations. */
.nav-alert-dropdown {
    visibility: hidden;
    opacity: 0;
    transform: translateY(-8px) scale(.97);
    pointer-events: none;
    position: absolute; top: calc(100% + 10px); right: 0;
    width: 340px;
    background: var(--nad-bg, #fff);
    border: 1px solid rgba(239,68,68,.18);
    border-radius: 16px;
    box-shadow: 0 16px 48px rgba(0,0,0,.16);
    z-index: 99999;
    overflow: hidden;
    transition: opacity .2s ease, transform .2s ease, visibility .2s ease;
}
.nav-alert-dropdown.open {
    visibility: visible;
    opacity: 1;
    transform: translateY(0) scale(1);
    pointer-events: auto;
}

/* Header */
.nad-header {
    display: flex; align-items: center; gap: 8px;
    padding: 12px 16px;
    background: linear-gradient(135deg, rgba(239,68,68,.07), rgba(255,107,61,.05));
    border-bottom: 1px solid rgba(239,68,68,.12);
    font-weight: 700; font-size: .85rem;
    color: var(--text, #111);
}
.nad-date { margin-left: auto; font-size: .72rem; color: var(--text-muted, #9CA3AF); font-weight: 500; }

/* Empty state */
.nad-empty {
    padding: 28px 16px;
    font-size: .83rem;
    color: var(--text-muted, #6B7280);
    text-align: center;
    line-height: 1.6;
}

/* Each alert row */
.nad-item {
    display: flex; gap: 10px; align-items: flex-start;
    padding: 12px 16px;
    border-bottom: 1px solid rgba(0,0,0,.05);
    transition: background .15s;
    cursor: default;
}
.nad-item:last-child { border-bottom: none; }
.nad-item:hover { background: rgba(239,68,68,.04); }
.nad-icon { font-size: 1.3rem; flex-shrink: 0; margin-top: 1px; }
.nad-title { font-weight: 700; font-size: .83rem; color: var(--text, #111827); margin-bottom: 2px; }
.nad-msg   { font-size: .76rem; color: var(--text-muted, #6B7280); line-height: 1.4; }

/* Colour accents */
.nad-red    { border-left: 3px solid #EF4444; }
.nad-green  { border-left: 3px solid #16a34a; }
.nad-yellow { border-left: 3px solid #F59E0B; }
.nad-blue   { border-left: 3px solid #2563eb; }

/* FIX 5: Dark-mode overrides — previously zero dark styles existed */
body.dark-theme {
    --nad-bg: #1A1A1A;
}
body.dark-theme .nav-alert-dropdown {
    border-color: rgba(255,255,255,.08);
    box-shadow: 0 16px 48px rgba(0,0,0,.55);
}
body.dark-theme .nad-header {
    background: linear-gradient(135deg, rgba(239,68,68,.12), rgba(255,107,61,.08));
    border-bottom-color: rgba(255,255,255,.07);
}
body.dark-theme .nad-item {
    border-bottom-color: rgba(255,255,255,.06);
}
body.dark-theme .nad-item:hover { background: rgba(239,68,68,.07); }
body.dark-theme .nav-alert-badge { border-color: #1A1A1A; }

/* ── Responsive ── */
@media (max-width: 1300px) { .nav-link-item { padding: 5px 6px; font-size: .77rem; } #navInner { gap: 6px; } }
@media (max-width: 1150px) { .nav-link-item { padding: 5px 5px; font-size: .75rem; } #navInner { gap: 4px; } #navLogoImgWrap { width: 58px; height: 33px; } }
@media (max-width: 991px) {
    #navMenu { display: none; }
    #navHamburger { display: flex !important; }
    /* FIX 6: .nav-icon-btn was hidden on mobile which killed the bell button.
       Exclude #navAlertWrap so the bell stays visible on all screen sizes. */
    .nav-ghost-btn, .nav-user-pill, .nav-cta-btn { display: none; }
    .nav-icon-btn:not(#navAlertWrap .nav-icon-btn) { display: none; }
    #navAlertWrap { display: inline-flex; }
    #navAlertWrap .nav-icon-btn { display: inline-flex !important; }
    #langToggle, #themeToggle { display: inline-flex; }
    /* FIX 7: on mobile the dropdown should be right-aligned and not overflow screen */
    .nav-alert-dropdown { width: 300px; right: 0; }
}
@media (max-width: 400px) {
    .nav-alert-dropdown { width: calc(100vw - 24px); right: -8px; }
}
@media (max-width: 480px) { #navInner { padding: 0 16px; } }
</style>

<script>
(function(){
    var nav       = document.getElementById('mainNav');
    var hamburger = document.getElementById('navHamburger');
    var drawer    = document.getElementById('mobileDrawer');
    var themeBtn  = document.getElementById('themeToggle');
    var themeIcon = document.getElementById('themeIcon');
    var langBtn   = document.getElementById('langToggle');
    var langLabel = document.getElementById('langLabel');
    var langFlag  = document.getElementById('langFlag');

    /* ══════════════════════════════════════════════════════
       ALERT BELL — JavaScript fixes
    ══════════════════════════════════════════════════════ */

    var alertBtn  = document.getElementById('navAlertBtn');
    var alertDrop = document.getElementById('navAlertDropdown');
    var alertWrap = document.getElementById('navAlertWrap');

    /* FIX 8: removed inline onclick="toggleAlertDropdown()" from HTML and
       replaced with a proper addEventListener so it fires reliably after
       the IIFE runs, with no global-scope race condition. */
    if (alertBtn && alertDrop) {
        alertBtn.addEventListener('click', function(e) {
            e.stopPropagation(); /* prevent the document click from closing it immediately */
            alertDrop.classList.toggle('open');
        });
    }

    /* FIX 9: close on outside click — was already present but kept here
       alongside the new listener for clarity */
    document.addEventListener('click', function(e) {
        if (alertWrap && !alertWrap.contains(e.target)) {
            if (alertDrop) alertDrop.classList.remove('open');
        }
    });

    /* FIX 10: close on Escape key */
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && alertDrop) alertDrop.classList.remove('open');
    });

    /* Keep the global function as a fallback (harmless) */
    window.toggleAlertDropdown = function() {
        if (alertDrop) alertDrop.classList.toggle('open');
    };

    /* ── Theme ── */
    function switchLogo(dark) {
        var svg = document.getElementById('navBusSvg');
        if (!svg) return;
        svg.style.filter = dark ? 'brightness(1.1)' : '';
    }
    function applyTheme(dark) {
        document.body.classList.toggle('dark-theme', dark);
        themeIcon.className = dark ? 'fas fa-sun' : 'fas fa-moon'; themeIcon.style.transition='transform .3s ease,opacity .3s ease'; themeIcon.style.transform='rotate(180deg) scale(1.1)'; themeIcon.style.opacity='0'; setTimeout(function(){ themeIcon.style.transform=''; themeIcon.style.opacity='1'; }, 300);
        switchLogo(dark);
    }
    // Logo already set by header.php inline script — only sync icon
    (function(){
        var dark = document.body.classList.contains('dark-theme');
        if (themeIcon) themeIcon.className = dark ? 'fas fa-sun' : 'fas fa-moon';
    })();
    applyTheme(localStorage.getItem('rbt-theme') === 'dark');
    themeBtn.addEventListener('click', function(){
        var d = document.body.classList.toggle('dark-theme');
        localStorage.setItem('rbt-theme', d ? 'dark' : 'light');
        themeIcon.className = d ? 'fas fa-sun' : 'fas fa-moon'; themeIcon.style.transition='transform .3s ease,opacity .3s ease'; themeIcon.style.transform='rotate(180deg) scale(1.1)'; themeIcon.style.opacity='0'; setTimeout(function(){ themeIcon.style.transform=''; themeIcon.style.opacity='1'; }, 300);
        switchLogo(d);
    });

    /* ── Language (full site) ── */
    function applyLang(urdu) {
        document.body.classList.toggle('urdu-mode', urdu);
        document.documentElement.setAttribute('dir',  urdu ? 'rtl' : 'ltr');
        document.documentElement.setAttribute('lang', urdu ? 'ur'  : 'en');
        langLabel.textContent = urdu ? 'EN' : 'اردو';
        langFlag.textContent  = urdu ? '🇬🇧' : '🇵🇰';
        langBtn.classList.toggle('en-mode', urdu);
        if (urdu) langLabel.style.fontFamily = "'Inter',sans-serif";
        else      langLabel.style.fontFamily = "'Noto Nastaliq Urdu',serif";
    }
    applyLang(localStorage.getItem('rbt-lang') === 'ur');
    langBtn.addEventListener('click', function(){
        var isUrdu = !document.body.classList.contains('urdu-mode');
        localStorage.setItem('rbt-lang', isUrdu ? 'ur' : 'en');
        applyLang(isUrdu);
    });

    /* ── Scroll ── */
    window.addEventListener('scroll', function(){
        nav.classList.toggle('scrolled', window.scrollY > 8);
    }, { passive: true });

    /* ── Hamburger ── */
    hamburger.addEventListener('click', function(){
        var open = drawer.classList.toggle('open');
        hamburger.classList.toggle('open', open);
    });
    drawer.querySelectorAll('.nav-drawer-link').forEach(function(l){
        l.addEventListener('click', function(){
            drawer.classList.remove('open');
            hamburger.classList.remove('open');
        });
    });

    function renderNotificationDropdown(items, unread) {
        if (!alertDrop) return;
        var badge = document.querySelector('.nav-alert-badge');
        if (badge) {
            badge.textContent = unread > 0 ? unread : '0';
            badge.style.display = unread > 0 ? 'flex' : 'none';
        }

        var headerHtml = '<div class="nad-header">' +
            '<i class="bi bi-bell-fill" style="color:#EF4444"></i>' +
            '<span>Notifications</span>' +
            '<span class="nad-date">' + new Date().toLocaleDateString() + '</span>' +
            '</div>';

        if (!items.length) {
            alertDrop.innerHTML = headerHtml + '<div class="nad-empty">✅ No new notifications right now.</div>';
            return;
        }

        var rows = items.map(function(item){
            var icon = item.icon || 'bi-bell-fill';
            var color = item.color || '#EF4444';
            var title = (item.title || 'Notification').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            var message = (item.message || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            var linkMarkup = item.link ? ' data-link="' + item.link.replace(/"/g, '&quot;') + '"' : '';
            return '<div class="nad-item"' + linkMarkup + ' style="cursor:' + (item.link ? 'pointer' : 'default') + ';">' +
                '<div class="nad-icon"><i class="' + icon + '" style="color:' + color + '"></i></div>' +
                '<div><div class="nad-title">' + title + '</div><div class="nad-msg">' + message + '</div></div>' +
                '</div>';
        }).join('');
        alertDrop.innerHTML = headerHtml + rows;
    }

    if (alertDrop) {
        alertDrop.addEventListener('click', function(e){
            var item = e.target.closest('.nad-item');
            if (!item) return;
            var link = item.getAttribute('data-link');
            if (!link) return;
            window.location.href = link;
        });
    }

    if (!window.__rbtNotificationPollingActive) {
        window.__rbtNotificationPollingActive = true;
        var refreshRbtNotifications = function(){
            if (window.location.pathname.includes('/admin/')) return;
            if (window.__rbtNotificationsInflight) return;
            window.__rbtNotificationsInflight = true;
            fetch('<?= APP_URL ?>/ajax/notifications.php?action=fetch', { credentials: 'same-origin' })
                .then(function(r){ return r.json(); })
                .then(function(data){
                    if (!data || !data.success) return;
                    renderNotificationDropdown(data.notifications || [], data.unread || 0);
                })
                .catch(function(){ })
                .finally(function(){ window.__rbtNotificationsInflight = false; });
        };
        refreshRbtNotifications();
        setInterval(refreshRbtNotifications, 5000);
    }
})();
</script>
