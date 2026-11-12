<?php
$adminPage = basename($_SERVER['PHP_SELF']);

// ── Badge counts from DB (safe fallback) ──────────────────────
function sbCount($pdo, $sql) {
    try { $n = (int)$pdo->query($sql)->fetchColumn(); return $n > 0 ? $n : null; }
    catch(Exception $e) { return null; }
}
$sb_pending_bookings  = sbCount($pdo, "SELECT COUNT(*) FROM bookings WHERE status='pending'");
$sb_pending_payments  = sbCount($pdo, "SELECT COUNT(*) FROM payments WHERE status='pending'");
$sb_active_buses      = sbCount($pdo, "SELECT COUNT(*) FROM buses WHERE status IN ('active','on_route')");
try {
    $sb_unread_notif = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read=0 AND user_id IS NULL")->fetchColumn();
} catch(Exception $e) { $sb_unread_notif = 0; }

// ── Menu structure ─────────────────────────────────────────────
// Format: 'file.php' => ['Label', 'fa-icon', badge_value_or_null]
$sbMenu = [
    'MAIN' => [
        'dashboard.php' => ['Dashboard', 'fa-tachometer-alt', null],
    ],
    'PEOPLE' => [
        'users.php'    => ['Users',    'fa-users',   null],
        'drivers.php'  => ['Drivers',  'fa-id-card', null],
        'employees.php'=> ['Employees','fa-user-tie', null],
    ],
    'FLEET' => [
        'buses.php'  => ['Buses',  'fa-bus',            null],
        'routes.php' => ['Routes', 'fa-route',           null],
        'stops.php'  => ['Stops',  'fa-map-marker-alt',  null],
    ],
    'OPERATIONS' => [
        'bookings.php'     => ['Bookings',     'fa-ticket-alt',    $sb_pending_bookings],
        'payments.php'     => ['Payments',     'fa-credit-card',   $sb_pending_payments],
        'tickets.php'      => ['Tickets',      'fa-qrcode',        null],
        'assign_driver.php'=> ['Assign Driver','fa-user-check',    null],
        'gps_tracking.php' => ['Live Tracking','fa-satellite-dish','LIVE'],
        'maintenance.php'  => ['Maintenance',  'fa-tools',         null],
    ],
    'ANALYTICS' => [
        'reports.php'  => ['Reports',     'fa-chart-bar',  null],
        'system_logs.php'=>['System Logs','fa-history',    null],
    ],
    'COMMUNICATION' => [
        'notifications.php'=> ['Notifications','fa-bell',        $sb_unread_notif ?: null],
        'support.php'      => ['Support',      'fa-headset',     null],
    ],
    'SYSTEM' => [
        'gps_devices.php'  => ['GPS Devices',  'fa-broadcast-tower', null],
        'settings.php'     => ['Settings',     'fa-cog',             null],
    ],
];

// Pages that belong to each dropdown group (for active detection)
$sbGroups = [
    'operations' => ['bookings.php','payments.php','tickets.php','gps_tracking.php','maintenance.php'],
    'analytics'  => ['reports.php','system_logs.php'],
    'comms'      => ['notifications.php','support.php'],
    'system'     => ['gps_devices.php','settings.php'],
    'people'     => ['users.php','drivers.php','employees.php'],
    'fleet'      => ['buses.php','routes.php','stops.php'],
];

function inGroup($pages, $current) {
    return in_array($current, $pages);
}
?>
<script>/* prevent theme flash */(function(){var t=localStorage.getItem('krb_admin_theme')||'';['dark-theme','theme-ocean','theme-emerald','theme-purple','theme-sunset','theme-arctic'].forEach(function(c){document.body.classList.remove(c);});if(t)document.body.classList.add(t);})();</script>
<aside class="admin-sidebar" id="adminSidebar">

    <!-- ── Logo ── -->
    <div class="sidebar-logo" id="sbLogo">
        <div class="sb-logo-inner">
            <div class="sb-logo-icon">
                <i class="fas fa-bus"></i>
            </div>
            <div class="sb-logo-text">
                <div class="sb-brand">KarachiRedBus</div>
                <div class="sb-tagline">Admin Panel</div>
            </div>
        </div>
        <button id="sidebarCollapseBtn" class="sb-collapse-btn" title="Collapse">
            <i class="fas fa-chevron-left" id="collapseIcon"></i>
        </button>
    </div>

    <!-- ── Search ── -->
    <div class="sb-search-wrap" id="sbSearchWrap">
        <div class="sb-search">
            <i class="fas fa-search sb-search-icon"></i>
            <input type="text" id="sbSearch" placeholder="Search menu..." autocomplete="off">
        </div>
    </div>

    <!-- ── Navigation ── -->
    <nav class="sidebar-menu" id="sidebarNav">

        <?php foreach ($sbMenu as $section => $items): ?>
        <div class="sb-section" data-section="<?= strtolower($section) ?>"><?= $section ?></div>

        <?php foreach ($items as $file => [$label, $icon, $badge]): ?>
        <?php
            $isActive = ($adminPage === $file);
            $isLive   = ($badge === 'LIVE');
            $badgeNum = (!$isLive && $badge) ? $badge : null;
        ?>
        <a href="<?= APP_URL ?>/admin/<?= $file ?>"
           class="sidebar-item<?= $isActive ? ' active' : '' ?>"
           data-label="<?= strtolower($label) ?>"
           title="<?= $label ?>">
            <i class="fas <?= $icon ?> sb-icon"></i>
            <span class="sb-label"><?= $label ?></span>
            <?php if ($isLive): ?>
                <span class="sb-live-badge">LIVE</span>
            <?php elseif ($badgeNum): ?>
                <span class="sb-count-badge"><?= $badgeNum > 99 ? '99+' : $badgeNum ?></span>
            <?php endif; ?>
        </a>
        <?php endforeach; ?>
        <?php endforeach; ?>

        <!-- ── Account ── -->
        <div class="sb-section">ACCOUNT</div>
        <a href="<?= APP_URL ?>/admin/profile.php"
           class="sidebar-item<?= $adminPage === 'profile.php' ? ' active' : '' ?>"
           data-label="admin profile" title="Admin Profile">
            <i class="fas fa-user-circle sb-icon"></i>
            <span class="sb-label">Admin Profile</span>
        </a>
        <a href="<?= APP_URL ?>/admin/logout.php" class="sidebar-item sb-logout" title="Logout">
            <i class="fas fa-sign-out-alt sb-icon"></i>
            <span class="sb-label">Logout</span>
        </a>

    </nav>

    <!-- ── Bottom user strip ── -->
    <div class="sb-user-strip" id="sbUserStrip">
        <a href="<?= APP_URL ?>/admin/profile.php" style="display:flex;align-items:center;gap:10px;flex:1;min-width:0;text-decoration:none">
            <?php
            $sbAdmin    = getLoggedInAdmin($pdo);
            $sbAvatarUrl = getAdminAvatarUrl($sbAdmin);
            ?>
            <?php if ($sbAvatarUrl): ?>
                <img src="<?= htmlspecialchars($sbAvatarUrl) ?>" class="sb-user-avatar" style="object-fit:cover;padding:0" alt="">
            <?php else: ?>
                <div class="sb-user-avatar"><?= strtoupper(substr($sbAdmin['name'] ?? 'A', 0, 1)) ?></div>
            <?php endif; ?>
            <div class="sb-user-info">
                <div class="sb-user-name"><?= htmlspecialchars($sbAdmin['name'] ?? 'Admin') ?></div>
                <div class="sb-user-role">Administrator</div>
            </div>
        </a>
        <a href="<?= APP_URL ?>/admin/logout.php" class="sb-user-logout" title="Logout">
            <i class="fas fa-sign-out-alt"></i>
        </a>
    </div>

</aside>

<!-- ── Mobile overlay ── -->
<div id="sbOverlay" onclick="closeSidebar()"></div>

<style>
/* ══════════════════════════════════════════════════════════════
   SIDEBAR — Complete Styles
══════════════════════════════════════════════════════════════ */

/* ── Base ── */
.admin-sidebar {
    width: 260px;
    min-height: 100vh;
    height: 100vh;
    background: var(--bg);
    border-right: 1px solid var(--glass-border);
    position: fixed; left: 0; top: 0;
    z-index: 200;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 2px 0 20px rgba(0,0,0,.07);
    transition: width .3s cubic-bezier(.4,0,.2,1),
                transform .3s cubic-bezier(.4,0,.2,1),
                background .3s, border-color .3s;
}

/* ── Logo ── */
.sidebar-logo {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 18px 16px;
    border-bottom: 1px solid var(--glass-border);
    flex-shrink: 0;
    min-height: 68px;
    transition: padding .3s;
}
.sb-logo-inner {
    display: flex;
    align-items: center;
    gap: 10px;
    overflow: hidden;
}
.sb-logo-icon {
    width: 36px; height: 36px;
    border-radius: 10px;
    background: linear-gradient(135deg,#EF4444,#FF6B3D);
    display: flex; align-items: center; justify-content: center;
    color: #fff; font-size: .9rem;
    flex-shrink: 0;
    box-shadow: 0 4px 12px rgba(239,68,68,.35);
    transition: transform .3s;
}
.sb-logo-icon:hover { transform: rotate(-8deg) scale(1.08); }
.sb-logo-text { overflow: hidden; }
.sb-brand {
    font-size: .95rem; font-weight: 800;
    color: var(--primary); line-height: 1;
    white-space: nowrap;
}
.sb-tagline {
    font-size: .62rem; color: var(--text-muted);
    font-weight: 400; margin-top: 2px;
    white-space: nowrap;
}
.sb-collapse-btn {
    background: none; border: none;
    cursor: pointer; color: var(--text-muted);
    width: 28px; height: 28px;
    border-radius: 7px;
    display: flex; align-items: center; justify-content: center;
    font-size: .8rem;
    transition: all .25s;
    flex-shrink: 0;
}
.sb-collapse-btn:hover { background: rgba(239,68,68,.1); color: #EF4444; }

/* ── Search ── */
.sb-search-wrap {
    padding: 10px 12px;
    border-bottom: 1px solid var(--glass-border);
    flex-shrink: 0;
    overflow: hidden;
    transition: all .3s;
}
.sb-search {
    display: flex;
    align-items: center;
    gap: 8px;
    background: var(--bg-alt);
    border: 1.5px solid var(--glass-border);
    border-radius: 9px;
    padding: 7px 10px;
    transition: border-color .2s;
}
.sb-search:focus-within { border-color: #EF4444; }
.sb-search-icon { color: var(--text-muted); font-size: .8rem; flex-shrink: 0; }
.sb-search input {
    background: none; border: none; outline: none;
    color: var(--text); font-size: .82rem;
    width: 100%; font-family: inherit;
}
.sb-search input::placeholder { color: var(--text-muted); }

/* ── Nav ── */
.sidebar-menu {
    flex: 1;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 8px 0 12px;
    scrollbar-width: thin;
    scrollbar-color: rgba(239,68,68,.3) transparent;
}
.sidebar-menu::-webkit-scrollbar { width: 3px; }
.sidebar-menu::-webkit-scrollbar-thumb { background: rgba(239,68,68,.3); border-radius: 2px; }

/* ── Section headers ── */
.sb-section {
    padding: 10px 16px 4px;
    font-size: .62rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    color: var(--text-muted);
    opacity: .6;
    white-space: nowrap;
    overflow: hidden;
    transition: opacity .3s, padding .3s;
    margin-top: 4px;
}

/* ── Items ── */
.sidebar-item {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 16px;
    color: var(--text-muted);
    text-decoration: none;
    font-size: .875rem;
    font-weight: 500;
    border-left: 3px solid transparent;
    transition: all .2s;
    position: relative;
    white-space: nowrap;
    overflow: hidden;
}
.sidebar-item:hover {
    color: #EF4444;
    background: rgba(239,68,68,.06);
    border-left-color: rgba(239,68,68,.4);
}
.sidebar-item.active {
    color: #EF4444;
    background: rgba(239,68,68,.09);
    border-left-color: #EF4444;
    font-weight: 600;
}
.sidebar-item.active .sb-icon {
    filter: drop-shadow(0 0 4px rgba(239,68,68,.5));
}
.sb-icon {
    width: 18px;
    text-align: center;
    font-size: .85rem;
    flex-shrink: 0;
    transition: transform .2s;
}
.sidebar-item:hover .sb-icon { transform: scale(1.15); }
.sb-label {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    transition: opacity .25s, width .3s;
}

/* ── Badges ── */
.sb-live-badge {
    margin-left: auto;
    background: #EF4444;
    color: #fff;
    font-size: .58rem;
    font-weight: 800;
    padding: 2px 6px;
    border-radius: 20px;
    letter-spacing: .4px;
    animation: sbBlink 1.4s ease-in-out infinite;
    flex-shrink: 0;
}
.sb-count-badge {
    margin-left: auto;
    background: linear-gradient(135deg,#EF4444,#FF6B3D);
    color: #fff;
    font-size: .62rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 20px;
    flex-shrink: 0;
    min-width: 20px;
    text-align: center;
}
@keyframes sbBlink { 0%,100%{opacity:1} 50%{opacity:.5} }

/* ── Logout item ── */
.sb-logout {
    color: #EF4444 !important;
    margin-top: 4px;
}
.sb-logout:hover { background: rgba(239,68,68,.1) !important; border-left-color: #EF4444 !important; }

/* ── User strip ── */
.sb-user-strip {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    border-top: 1px solid var(--glass-border);
    flex-shrink: 0;
    overflow: hidden;
    transition: padding .3s;
}
.sb-user-avatar {
    width: 32px; height: 32px;
    border-radius: 50%;
    background: linear-gradient(135deg,#EF4444,#FF6B3D);
    display: flex; align-items: center; justify-content: center;
    font-weight: 800; font-size: .82rem; color: #fff;
    flex-shrink: 0;
}
.sb-user-info { flex: 1; overflow: hidden; }
.sb-user-name {
    font-size: .8rem; font-weight: 700;
    color: var(--text); white-space: nowrap;
    overflow: hidden; text-overflow: ellipsis;
}
.sb-user-role { font-size: .68rem; color: var(--text-muted); }
.sb-user-logout {
    color: var(--text-muted);
    font-size: .85rem;
    padding: 5px;
    border-radius: 6px;
    transition: all .2s;
    flex-shrink: 0;
}
.sb-user-logout:hover { color: #EF4444; background: rgba(239,68,68,.1); }

/* ── Collapsed state ── */
.admin-sidebar.collapsed { width: 64px; }
.admin-sidebar.collapsed .sb-section,
.admin-sidebar.collapsed .sb-label,
.admin-sidebar.collapsed .sb-live-badge,
.admin-sidebar.collapsed .sb-count-badge,
.admin-sidebar.collapsed .sb-logo-text,
.admin-sidebar.collapsed .sb-search-wrap,
.admin-sidebar.collapsed .sb-user-info,
.admin-sidebar.collapsed .sb-user-logout { display: none; }
.admin-sidebar.collapsed .sidebar-logo { justify-content: center; padding: 16px 12px; }
.admin-sidebar.collapsed .sb-collapse-btn { margin-left: 0; }
.admin-sidebar.collapsed #collapseIcon { transform: rotate(180deg); }
.admin-sidebar.collapsed .sidebar-item { justify-content: center; padding: 12px 0; border-left: none; }
.admin-sidebar.collapsed .sidebar-item:hover,
.admin-sidebar.collapsed .sidebar-item.active { border-left: none; border-radius: 0; }
.admin-sidebar.collapsed .sb-user-strip { justify-content: center; padding: 12px 0; }
.admin-sidebar.collapsed + .admin-content { margin-left: 64px; }

/* ── Tooltip on collapsed ── */
.admin-sidebar.collapsed .sidebar-item::after {
    content: attr(title);
    position: absolute;
    left: 68px;
    background: #1a1a1a;
    color: #fff;
    padding: 5px 10px;
    border-radius: 7px;
    font-size: .78rem;
    white-space: nowrap;
    pointer-events: none;
    opacity: 0;
    transform: translateX(-6px);
    transition: all .2s;
    z-index: 999;
    box-shadow: 0 4px 16px rgba(0,0,0,.25);
}
.admin-sidebar.collapsed .sidebar-item:hover::after {
    opacity: 1;
    transform: translateX(0);
}

/* ── Search highlight ── */
.sidebar-item.sb-hidden { display: none; }
.sidebar-item.sb-highlight .sb-label {
    color: #EF4444;
    font-weight: 700;
}

/* ── Mobile overlay ── */
#sbOverlay {
    display: none;
    position: fixed; inset: 0;
    background: rgba(0,0,0,.45);
    z-index: 199;
    backdrop-filter: blur(2px);
}
#sbOverlay.show { display: block; }

/* ── Admin content margin ── */
.admin-content {
    margin-left: 260px;
    min-height: 100vh;
    background: var(--bg-alt);
    transition: margin-left .3s cubic-bezier(.4,0,.2,1);
}

/* ── Dark theme ── */
body.dark-theme .admin-sidebar,
body.theme-ocean .admin-sidebar,
body.theme-emerald .admin-sidebar,
body.theme-purple .admin-sidebar,
body.theme-sunset .admin-sidebar {
    box-shadow: 2px 0 20px rgba(0,0,0,.5);
}
body.dark-theme .admin-sidebar {
    background: #141414;
    border-right-color: rgba(255,255,255,.07);
}
body.dark-theme .sidebar-logo,
body.dark-theme .sb-search-wrap,
body.dark-theme .sb-user-strip { border-color: rgba(255,255,255,.07); }
body.dark-theme .sb-search { background: #1a1a1a; border-color: rgba(255,255,255,.1); }
body.dark-theme .sb-search input { color: #F9FAFB; }
body.dark-theme .sidebar-item { color: #9CA3AF; }
body.dark-theme .sidebar-item:hover { color: #EF4444; background: rgba(239,68,68,.08); }
body.dark-theme .sidebar-item.active { color: #EF4444; background: rgba(239,68,68,.1); }
body.dark-theme .sb-section { color: #4B5563; }
body.dark-theme .sb-user-name { color: #F9FAFB; }
body.dark-theme .admin-sidebar.collapsed .sidebar-item::after { background: #2a2a2a; }
body.dark-theme .admin-content { background: #0D0D0D; }

/* ── Ocean theme sidebar ── */
body.theme-ocean .admin-sidebar { background:#0F1629; border-right-color:rgba(59,130,246,.15); }
body.theme-ocean .sidebar-logo,
body.theme-ocean .sb-search-wrap,
body.theme-ocean .sb-user-strip { border-color:rgba(59,130,246,.15); }
body.theme-ocean .sb-search { background:#1a2540; border-color:rgba(59,130,246,.2); }
body.theme-ocean .sb-search input { color:#F0F6FF; }
body.theme-ocean .sidebar-item { color:#94A3B8; }
body.theme-ocean .sidebar-item:hover { color:#3B82F6; background:rgba(59,130,246,.08); border-left-color:rgba(59,130,246,.4); }
body.theme-ocean .sidebar-item.active { color:#3B82F6; background:rgba(59,130,246,.1); border-left-color:#3B82F6; }
body.theme-ocean .sb-section { color:#475569; }
body.theme-ocean .sb-user-name { color:#F0F6FF; }
body.theme-ocean .admin-content { background:#0A0F1E; }

/* ── Emerald theme sidebar ── */
body.theme-emerald .admin-sidebar { background:#0A1F1C; border-right-color:rgba(16,185,129,.15); }
body.theme-emerald .sidebar-logo,
body.theme-emerald .sb-search-wrap,
body.theme-emerald .sb-user-strip { border-color:rgba(16,185,129,.15); }
body.theme-emerald .sb-search { background:#0f2e28; border-color:rgba(16,185,129,.2); }
body.theme-emerald .sb-search input { color:#ECFDF5; }
body.theme-emerald .sidebar-item { color:#6EE7B7; }
body.theme-emerald .sidebar-item:hover { color:#10B981; background:rgba(16,185,129,.08); border-left-color:rgba(16,185,129,.4); }
body.theme-emerald .sidebar-item.active { color:#10B981; background:rgba(16,185,129,.1); border-left-color:#10B981; }
body.theme-emerald .sb-section { color:#2d6a5e; }
body.theme-emerald .sb-user-name { color:#ECFDF5; }
body.theme-emerald .admin-content { background:#061412; }

/* ── Purple theme sidebar ── */
body.theme-purple .admin-sidebar { background:#130F24; border-right-color:rgba(139,92,246,.15); }
body.theme-purple .sidebar-logo,
body.theme-purple .sb-search-wrap,
body.theme-purple .sb-user-strip { border-color:rgba(139,92,246,.15); }
body.theme-purple .sb-search { background:#1e1535; border-color:rgba(139,92,246,.2); }
body.theme-purple .sb-search input { color:#F5F3FF; }
body.theme-purple .sidebar-item { color:#C4B5FD; }
body.theme-purple .sidebar-item:hover { color:#8B5CF6; background:rgba(139,92,246,.08); border-left-color:rgba(139,92,246,.4); }
body.theme-purple .sidebar-item.active { color:#8B5CF6; background:rgba(139,92,246,.1); border-left-color:#8B5CF6; }
body.theme-purple .sb-section { color:#5b4a8a; }
body.theme-purple .sb-user-name { color:#F5F3FF; }
body.theme-purple .admin-content { background:#0D0A1A; }

/* ── Sunset theme sidebar ── */
body.theme-sunset .admin-sidebar { background:#1C1005; border-right-color:rgba(249,115,22,.15); }
body.theme-sunset .sidebar-logo,
body.theme-sunset .sb-search-wrap,
body.theme-sunset .sb-user-strip { border-color:rgba(249,115,22,.15); }
body.theme-sunset .sb-search { background:#2a1808; border-color:rgba(249,115,22,.2); }
body.theme-sunset .sb-search input { color:#FFF7ED; }
body.theme-sunset .sidebar-item { color:#FED7AA; }
body.theme-sunset .sidebar-item:hover { color:#F97316; background:rgba(249,115,22,.08); border-left-color:rgba(249,115,22,.4); }
body.theme-sunset .sidebar-item.active { color:#F97316; background:rgba(249,115,22,.1); border-left-color:#F97316; }
body.theme-sunset .sb-section { color:#7c4a1a; }
body.theme-sunset .sb-user-name { color:#FFF7ED; }
body.theme-sunset .admin-content { background:#120A02; }

/* ── Arctic theme sidebar ── */
body.theme-arctic .admin-sidebar { background:#fff; border-right-color:#BAE6FD; }
body.theme-arctic .sidebar-logo,
body.theme-arctic .sb-search-wrap,
body.theme-arctic .sb-user-strip { border-color:#BAE6FD; }
body.theme-arctic .sb-search { background:#E0F2FE; border-color:#BAE6FD; }
body.theme-arctic .sb-search input { color:#0C4A6E; }
body.theme-arctic .sidebar-item { color:#0369A1; }
body.theme-arctic .sidebar-item:hover { color:#0EA5E9; background:rgba(14,165,233,.08); border-left-color:rgba(14,165,233,.4); }
body.theme-arctic .sidebar-item.active { color:#0EA5E9; background:rgba(14,165,233,.1); border-left-color:#0EA5E9; }
body.theme-arctic .sb-section { color:#7dd3fc; }
body.theme-arctic .sb-user-name { color:#0C4A6E; }
body.theme-arctic .admin-content { background:#F0F9FF; }

/* ── Responsive ── */
@media (max-width: 991px) {
    .admin-sidebar {
        transform: translateX(-100%);
        width: 260px !important;
    }
    .admin-sidebar.open {
        transform: translateX(0);
    }
    .admin-sidebar.open ~ #sbOverlay,
    #sbOverlay.show { display: block; }
    .admin-content { margin-left: 0 !important; }
    .admin-sidebar.collapsed .sidebar-item::after { display: none; }
}
@media (max-width: 480px) {
    .admin-sidebar { width: 240px !important; }
}
</style>

<script>
(function () {
    var sb       = document.getElementById('adminSidebar');
    var colBtn   = document.getElementById('sidebarCollapseBtn');
    var colIcon  = document.getElementById('collapseIcon');
    var overlay  = document.getElementById('sbOverlay');
    var search   = document.getElementById('sbSearch');
    var content  = document.querySelector('.admin-content');

    // ── Collapse (desktop) ──────────────────────────────────────
    var isCollapsed = localStorage.getItem('sb-collapsed') === '1';
    function applyCollapse(c) {
        sb.classList.toggle('collapsed', c);
        if (content) content.style.marginLeft = c ? '64px' : '';
        localStorage.setItem('sb-collapsed', c ? '1' : '0');
    }
    applyCollapse(isCollapsed);

    colBtn && colBtn.addEventListener('click', function () {
        isCollapsed = !isCollapsed;
        applyCollapse(isCollapsed);
    });

    // ── Mobile open/close ───────────────────────────────────────
    window.openSidebar = function () {
        sb.classList.add('open');
        overlay && overlay.classList.add('show');
        document.body.style.overflow = 'hidden';
    };
    window.closeSidebar = function () {
        sb.classList.remove('open');
        overlay && overlay.classList.remove('show');
        document.body.style.overflow = '';
    };
    window.toggleSidebar = function () {
        sb.classList.contains('open') ? closeSidebar() : openSidebar();
    };

    // Close on drawer link click (mobile)
    sb.querySelectorAll('.sidebar-item').forEach(function (a) {
        a.addEventListener('click', function () {
            if (window.innerWidth < 992) closeSidebar();
        });
    });

    // ── Live search ─────────────────────────────────────────────
    search && search.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        var items = sb.querySelectorAll('.sidebar-item[data-label]');
        var sections = sb.querySelectorAll('.sb-section');

        if (!q) {
            items.forEach(function (i) {
                i.classList.remove('sb-hidden', 'sb-highlight');
            });
            sections.forEach(function (s) { s.style.display = ''; });
            return;
        }

        // Hide/show items
        var sectionHits = {};
        items.forEach(function (item) {
            var label = item.dataset.label || '';
            var match = label.includes(q);
            item.classList.toggle('sb-hidden', !match);
            item.classList.toggle('sb-highlight', match);
            if (match) {
                // find preceding section
                var prev = item.previousElementSibling;
                while (prev) {
                    if (prev.classList.contains('sb-section')) {
                        sectionHits[prev.dataset.section || prev.textContent] = true;
                        break;
                    }
                    prev = prev.previousElementSibling;
                }
            }
        });

        sections.forEach(function (s) {
            var key = s.dataset.section || s.textContent;
            s.style.display = sectionHits[key] ? '' : 'none';
        });
    });

    // ── Scroll active item into view ────────────────────────────
    var active = sb.querySelector('.sidebar-item.active');
    if (active) {
        setTimeout(function () {
            active.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }, 200);
    }

    // ── Theme persistence (re-apply on load) ────────────────────
    (function(){
        var t = localStorage.getItem('krb_admin_theme') || '';
        var all = ['dark-theme','theme-ocean','theme-emerald','theme-purple','theme-sunset','theme-arctic'];
        all.forEach(function(c){ document.body.classList.remove(c); });
        if (t) document.body.classList.add(t);
    })();
})();
</script>
