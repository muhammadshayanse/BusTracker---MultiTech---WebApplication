<?php
$pageTitle = 'Home';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
 
// Fetch stats
$totalBuses    = $pdo->query("SELECT COUNT(*) FROM buses WHERE status != 'maintenance'")->fetchColumn();
$totalRoutes   = $pdo->query("SELECT COUNT(*) FROM routes WHERE status = 'active'")->fetchColumn();
$totalBookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'completed'")->fetchColumn();
$totalUsers    = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
 
// Fetch popular routes
$routes = $pdo->query("
    SELECT r.*, s1.name AS from_name, s2.name AS to_name
    FROM routes r
    JOIN stations s1 ON r.from_station_id = s1.id
    JOIN stations s2 ON r.to_station_id = s2.id
    WHERE r.status = 'active' LIMIT 6
")->fetchAll();
 
// Fetch stations for booking form
$stations = $pdo->query("SELECT * FROM stations WHERE status = 'active' ORDER BY name")->fetchAll();
?>
 
<div id="rbt-site-content">
 
<!-- Hero Section -->
<section class="hero-section">
    <div class="container position-relative" style="z-index:1">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <div class="fade-in">
                    <span class="route-badge mb-3 d-inline-block">
                        <i class="fas fa-star me-1"></i> Karachi's #1 Bus Service
                    </span>
                    <h1 class="hero-title">
                        Smart City<br>
                        <span class="highlight">Transport</span><br>
                        System
                    </h1>
                    <p class="hero-subtitle">
                        Book tickets, track buses in real-time, and travel comfortably across Karachi with KarachiRedBus.
                    </p>
                    <div class="d-flex gap-3 flex-wrap">
                        <a href="booking.php" class="btn-primary-red">
                            <i class="fas fa-ticket-alt"></i> Book Now
                        </a>
                        <a href="tracking.php" class="btn-outline-red">
                            <i class="fas fa-map-marker-alt"></i> Live Track
                        </a>
                    </div>
                    <div class="d-flex gap-4 mt-4">
                        <div>
                            <strong style="color:var(--primary);font-size:1.3rem"><?= $totalBuses ?>+</strong>
                            <div style="color:var(--text-muted);font-size:.8rem">Active Buses</div>
                        </div>
                        <div>
                            <strong style="color:var(--primary);font-size:1.3rem"><?= $totalRoutes ?>+</strong>
                            <div style="color:var(--text-muted);font-size:.8rem">Routes</div>
                        </div>
                        <div>
                            <strong style="color:var(--primary);font-size:1.3rem"><?= number_format($totalBookings) ?>+</strong>
                            <div style="color:var(--text-muted);font-size:.8rem">Happy Riders</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <!-- Track Your Bus Card -->
                <div class="track-card" id="trackCard">
 
                    <!-- Card Header -->
                    <div class="track-card-header">
                        <div class="track-icon-wrap">
                            <i class="fas fa-satellite-dish" id="trackPulseIcon"></i>
                        </div>
                        <div class="flex-grow-1">
                            <h4 class="track-title">Track Your Bus</h4>
                            <p class="track-subtitle">Track your bus in real-time with live GPS updates.</p>
                        </div>

                    </div>
 
                    <!-- Form -->
                    <div id="trackForm">
                        <div class="tc-field">
                            <label class="tc-label">Bus Number</label>
                            <input type="text" id="tcBusNumber" class="tc-input"
                                   placeholder="Enter Bus Number (e.g. KRB-102)">
                        </div>
                        <div class="tc-field">
                            <label class="tc-label">Route</label>
                            <select id="tcRoute" class="tc-input">
                                <option value="">Select Route</option>
                                <option>Red Line</option>
                                <option>Green Line</option>
                                <option>Orange Line</option>
                                <option>Blue Line</option>
                                <option>Airport Route</option>
                            </select>
                        </div>
                        <div class="tc-field">
                            <label class="tc-label">Tracking ID <span style="opacity:.55">(optional)</span></label>
                            <input type="text" id="tcTrackId" class="tc-input"
                                   placeholder="Enter Tracking ID">
                        </div>
                        <div class="tc-btn-row">
                            <button class="tc-btn-primary" id="tcTrackBtn" onclick="startTracking()">
                                <span id="tcBtnContent">
                                    <i class="fas fa-map-marker-alt"></i> Track Bus
                                </span>
                                <span id="tcBtnLoader" style="display:none">
                                    <i class="fas fa-circle-notch fa-spin"></i> Locating...
                                </span>
                            </button>
                            <a href="tracking.php" class="tc-btn-secondary">
                                <i class="fas fa-map"></i> Live Map
                            </a>
                        </div>
                    </div>
 
                </div><!-- /track-card -->
 
                <!-- Card CSS -->
                <style>
                /* ── Track Card CSS variables ── */
                .track-card {
                    --tc-bg:               #ffffff;
                    --tc-border:           #e5e7eb;
                    --tc-border-strong:    rgba(229,57,53,.45);
                    --tc-text:             #111827;
                    --tc-text-muted:       #6B7280;
                    --tc-input-bg:         #ffffff;
                    --tc-input-border:     #e5e7eb;
                    --tc-input-placeholder:#9CA3AF;
                    --tc-secondary-bg:     #F8FAFC;
                    --tc-secondary-border: #e5e7eb;
                    --tc-secondary-text:   #374151;
                    --tc-shadow:           0 4px 24px rgba(0,0,0,.08), 0 0 0 1px rgba(229,57,53,.04);
                    --tc-shadow-hover:     0 12px 40px rgba(0,0,0,.13), 0 0 32px rgba(229,57,53,.10);

                    border:        1px solid var(--tc-border);
                    border-radius: 20px;
                    padding:       1.8rem;
                    box-shadow:    var(--tc-shadow);
                    animation:     tcFloat 4s ease-in-out infinite, tcFadeIn .6s ease both;
                    transition:    transform .3s ease, box-shadow .3s ease, border-color .3s ease,
                                   background .3s ease, color .3s ease;
                    position:      relative;
                    overflow:      hidden;
                    color:         var(--tc-text);
                    background:    transparent;
                }

                /* ── Dark theme — follows body.dark-theme ── */
                body.dark-theme .track-card {
                    --tc-bg:               #1b1b1b;
                    --tc-border:           rgba(255,255,255,.08);
                    --tc-border-strong:    rgba(229,57,53,.50);
                    --tc-text:             #ffffff;
                    --tc-text-muted:       #9CA3AF;
                    --tc-input-bg:         #2b2b2b;
                    --tc-input-border:     rgba(255,255,255,.10);
                    --tc-input-placeholder:rgba(255,255,255,.35);
                    --tc-secondary-bg:     rgba(255,255,255,.06);
                    --tc-secondary-border: rgba(255,255,255,.12);
                    --tc-secondary-text:   rgba(255,255,255,.80);
                    --tc-shadow:           0 8px 40px rgba(0,0,0,.55), 0 0 0 1px rgba(229,57,53,.06);
                    --tc-shadow-hover:     0 16px 56px rgba(0,0,0,.65), 0 0 48px rgba(229,57,53,.18);
                    backdrop-filter:       blur(20px);
                    -webkit-backdrop-filter: blur(20px);
                }

                /* Animated border glow sweep */
                .track-card::before {
                    content: '';
                    position: absolute;
                    inset: -1px;
                    border-radius: 20px;
                    background: conic-gradient(
                        from var(--angle, 0deg),
                        transparent 60%,
                        rgba(229,57,53,0.4) 80%,
                        transparent 100%
                    );
                    z-index: 0;
                    animation: tcBorderSpin 4s linear infinite;
                    opacity: 0.4;
                }
                .track-card::after {
                    content: '';
                    position: absolute;
                    inset: 1px;
                    border-radius: 19px;
                    background: var(--tc-bg);
                    z-index: 0;
                    transition: background .3s ease;
                }
                .track-card > * { position: relative; z-index: 1; }
                .track-card:hover {
                    transform: translateY(-6px);
                    box-shadow: var(--tc-shadow-hover);
                    border-color: var(--tc-border-strong);
                }
                @keyframes tcFloat {
                    0%,100% { transform: translateY(0); }
                    50%     { transform: translateY(-8px); }
                }
                .track-card:hover { animation: none; }
                @keyframes tcFadeIn {
                    from { opacity:0; transform: translateY(24px); }
                    to   { opacity:1; transform: translateY(0); }
                }
                @keyframes tcBorderSpin {
                    to { --angle: 360deg; }
                }
                @property --angle {
                    syntax: '<angle>';
                    initial-value: 0deg;
                    inherits: false;
                }

                /* Header */
                .track-card-header {
                    display: flex;
                    align-items: center;
                    gap: 14px;
                    margin-bottom: 1.4rem;
                    padding-bottom: 1rem;
                    border-bottom: 1px solid var(--tc-border);
                }
                .track-icon-wrap {
                    width: 46px; height: 46px;
                    background: linear-gradient(135deg, rgba(229,57,53,0.15), rgba(255,107,53,0.10));
                    border: 1px solid rgba(229,57,53,0.3);
                    border-radius: 12px;
                    display: flex; align-items: center; justify-content: center;
                    font-size: 1.2rem; color: #E53935;
                    flex-shrink: 0;
                    animation: tcPulse 2s ease-in-out infinite;
                }
                @keyframes tcPulse {
                    0%,100% { box-shadow: 0 0 0 0 rgba(229,57,53,0.4); }
                    50%     { box-shadow: 0 0 0 8px rgba(229,57,53,0); }
                }
                .track-title {
                    font-size: 1.1rem; font-weight: 700;
                    color: var(--tc-text); margin: 0 0 2px;
                }
                .track-subtitle {
                    font-size: 0.78rem; color: var(--tc-text-muted);
                    margin: 0; line-height: 1.4;
                }

                /* Fields */
                .tc-field { margin-bottom: 0.9rem; }
                .tc-label {
                    display: block;
                    font-size: 0.78rem; font-weight: 600;
                    color: var(--tc-text-muted);
                    margin-bottom: 5px;
                    letter-spacing: 0.4px;
                }
                .tc-input {
                    width: 100%;
                    background: var(--tc-input-bg);
                    border: 1px solid var(--tc-input-border);
                    color: var(--tc-text);
                    border-radius: 10px;
                    padding: 9px 13px;
                    font-size: 0.875rem;
                    outline: none;
                    transition: border-color .25s, box-shadow .25s, background .25s, color .25s;
                    font-family: inherit;
                    appearance: none;
                    -webkit-appearance: none;
                }
                .tc-input::placeholder { color: var(--tc-input-placeholder); }
                .tc-input option { background: var(--tc-bg); color: var(--tc-text); }
                .tc-input:focus {
                    border-color: #E53935;
                    background: rgba(229,57,53,0.06);
                    box-shadow: 0 0 0 3px rgba(229,57,53,0.15);
                }
                .tc-input.tc-error {
                    border-color: #FF6B35;
                    box-shadow: 0 0 0 3px rgba(255,107,53,0.2);
                    animation: tcShake .3s ease;
                }
                @keyframes tcShake {
                    0%,100% { transform: translateX(0); }
                    25%     { transform: translateX(-6px); }
                    75%     { transform: translateX(6px); }
                }

                /* Buttons */
                .tc-btn-row {
                    display: flex; gap: 10px;
                    margin-top: 1rem;
                }
                .tc-btn-primary {
                    flex: 1;
                    background: linear-gradient(135deg, #E53935, #FF6B35);
                    color: #fff; border: none;
                    padding: 10px 18px;
                    border-radius: 10px;
                    font-size: 0.875rem; font-weight: 600;
                    cursor: pointer;
                    display: flex; align-items: center; justify-content: center; gap: 7px;
                    box-shadow: 0 4px 16px rgba(229,57,53,0.4);
                    transition: transform .25s, box-shadow .25s;
                    position: relative; overflow: hidden;
                }
                .tc-btn-primary::after {
                    content: '';
                    position: absolute; inset: 0;
                    background: radial-gradient(circle at center, rgba(255,255,255,0.25) 0%, transparent 70%);
                    opacity: 0; transition: opacity .4s;
                }
                .tc-btn-primary:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 8px 28px rgba(229,57,53,0.6);
                }
                .tc-btn-primary:active::after { opacity: 1; }
                .tc-btn-primary:disabled { opacity: .75; cursor: not-allowed; }
                .tc-btn-secondary {
                    flex: 1;
                    background: var(--tc-secondary-bg);
                    color: var(--tc-secondary-text);
                    border: 1px solid var(--tc-secondary-border);
                    padding: 10px 18px;
                    border-radius: 10px;
                    font-size: 0.875rem; font-weight: 500;
                    text-decoration: none;
                    display: flex; align-items: center; justify-content: center; gap: 7px;
                    transition: all .25s;
                }
                .tc-btn-secondary:hover {
                    color: var(--tc-text);
                    background: rgba(229,57,53,0.10);
                    border-color: rgba(229,57,53,0.35);
                    transform: translateY(-2px);
                }

                @media (max-width: 576px) {
                    .track-card { padding: 1.3rem; }
                }
                </style>
 
                <!-- Card JS -->
                <script>
                (function(){
                    /* ---- Tracking: redirect to tracking.php ---- */
                    function shake(id) {
                        var el = document.getElementById(id);
                        el.classList.add('tc-error');
                        setTimeout(function(){ el.classList.remove('tc-error'); }, 600);
                    }
 
                    window.startTracking = function() {
                        var busNum  = document.getElementById('tcBusNumber').value.trim();
                        var route   = document.getElementById('tcRoute').value;
                        var trackId = document.getElementById('tcTrackId').value.trim();
                        var valid   = true;
 
                        ['tcBusNumber','tcRoute'].forEach(function(id){
                            document.getElementById(id).classList.remove('tc-error');
                        });
 
                        // Bus number is required to actually track a bus.
                        if (!busNum) { shake('tcBusNumber'); valid = false; }
                        if (!route)  { shake('tcRoute');     valid = false; }
                        if (!valid) return;
 
                        document.getElementById('tcBtnContent').style.display = 'none';
                        document.getElementById('tcBtnLoader').style.display  = 'flex';
                        document.getElementById('tcTrackBtn').disabled = true;
 
                        var params = new URLSearchParams();
                        params.set('bus', busNum);
                        params.set('route', route);
                        if (trackId) params.set('trackId', trackId);
                        params.set('autotrack', '1'); // tells tracking.php to start tracking this bus immediately
 
                        // Small delay just so the loading state is visible before navigating.
                        setTimeout(function(){
                            window.location.href = 'tracking.php?' + params.toString();
                        }, 500);
                    };
                })();
                </script>
 
            </div>
        </div>
    </div>
</section>
 
<!-- Stats Section -->
<section class="py-5" style="background:var(--dark-2)">
    <div class="container">
        <div class="row g-4 text-center">
            <div class="col-6 col-md-3">
                <div class="stat-card">
                    <span class="stat-number" data-target="<?= $totalBuses ?>"><?= $totalBuses ?></span>
                    <div class="stat-label"><i class="fas fa-bus me-1"></i> Active Buses</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card">
                    <span class="stat-number" data-target="<?= $totalRoutes ?>"><?= $totalRoutes ?></span>
                    <div class="stat-label"><i class="fas fa-route me-1"></i> Routes</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card">
                    <span class="stat-number" data-target="<?= $totalBookings ?>" data-suffix="+"><?= $totalBookings ?>+</span>
                    <div class="stat-label"><i class="fas fa-users me-1"></i> Happy Riders</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-card">
                    <span class="stat-number" data-target="24">24</span>
                    <div class="stat-label"><i class="fas fa-clock me-1"></i> Hours Service</div>
                </div>
            </div>
        </div>
    </div>
</section>
 
<!-- Popular Routes -->
<section class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">Popular <span>Routes</span></h2>
            <div class="section-divider mx-auto"></div>
            <p class="section-subtitle">Most traveled routes in Karachi</p>
        </div>
        <div class="row g-4">
            <?php foreach ($routes as $route): ?>
            <div class="col-md-6 col-lg-4">
                <div class="route-card" onclick="window.location='booking.php?route=<?= $route['id'] ?>'">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <span class="route-badge"><?= htmlspecialchars($route['route_number']) ?></span>
                        <strong style="color:var(--primary)"><?= formatCurrency($route['base_fare']) ?></strong>
                    </div>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="fas fa-circle" style="color:var(--success);font-size:.6rem"></i>
                        <span style="font-weight:600"><?= htmlspecialchars($route['from_name']) ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-2 mb-3" style="padding-left:4px">
                        <div style="width:2px;height:20px;background:var(--glass-border);margin-left:3px"></div>
                    </div>
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <i class="fas fa-map-marker-alt" style="color:var(--primary);font-size:.8rem"></i>
                        <span style="font-weight:600"><?= htmlspecialchars($route['to_name']) ?></span>
                    </div>
                    <div class="d-flex gap-3" style="color:var(--text-muted);font-size:.85rem">
                        <span><i class="fas fa-road me-1"></i><?= $route['distance_km'] ?> km</span>
                        <span><i class="fas fa-clock me-1"></i><?= $route['duration_minutes'] ?> min</span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="text-center mt-4">
            <a href="routes.php" class="btn-outline-red">
                <i class="fas fa-th-list"></i> View All Routes
            </a>
        </div>
    </div>
</section>
 
<!-- Features Section -->
<section class="py-5" style="background:var(--dark-2)">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">Why Choose <span>Us?</span></h2>
            <div class="section-divider mx-auto"></div>
        </div>
        <div class="row g-4">
            <?php
            $features = [
                ['fas fa-map-marker-alt', 'Live GPS Tracking', 'Track your bus in real-time on Google Maps with accurate ETA.'],
                ['fas fa-shield-alt',     'Safe & Secure',     'All buses are GPS monitored with trained professional drivers.'],
                ['fas fa-mobile-alt',     'Easy Booking',      'Book tickets online in seconds. Get QR code instantly.'],
                ['fas fa-credit-card',    'Multiple Payments', 'Pay via Cash, Card, JazzCash, or EasyPaisa.'],
                ['fas fa-snowflake',      'AC Buses',          'Comfortable air-conditioned buses for a premium experience.'],
                ['fas fa-headset',        '24/7 Support',      'Round-the-clock customer support for all your queries.'],
            ];
            foreach ($features as [$icon, $title, $desc]):
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="glass-card text-center">
                    <div style="width:60px;height:60px;background:rgba(230,57,70,0.1);border-radius:12px;
                                display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.5rem;color:var(--primary)">
                        <i class="<?= $icon ?>"></i>
                    </div>
                    <h5 style="font-weight:700;margin-bottom:.5rem"><?= $title ?></h5>
                    <p style="color:var(--text-muted);font-size:.9rem;margin:0"><?= $desc ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
 
<!-- Testimonials -->
<section class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">What Riders <span>Say</span></h2>
            <div class="section-divider mx-auto"></div>
        </div>
        <div class="row g-4">
            <?php
            $testimonials = [
                ['Ali Hassan',    'Student',          4, 'Best bus service in Karachi! Online booking is super easy and buses are always on time.'],
                ['Fatima Malik',  'Working Professional', 5, 'AC buses are very comfortable. Live tracking feature is amazing, I always know when my bus arrives.'],
                ['Usman Ahmed',   'Business Owner',   5, 'JazzCash payment option is very convenient. Highly recommend KarachiRedBus!'],
            ];
            foreach ($testimonials as [$name, $role, $rating, $text]):
            ?>
            <div class="col-md-4">
                <div class="glass-card">
                    <div class="d-flex gap-1 mb-3">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fas fa-star" style="color:<?= $i <= $rating ? 'var(--warning)' : 'var(--dark-4)' ?>;font-size:.9rem"></i>
                        <?php endfor; ?>
                    </div>
                    <p style="color:var(--text-muted);font-size:.9rem;margin-bottom:1rem">"<?= $text ?>"</p>
                    <div class="d-flex align-items-center gap-2">
                        <div style="width:38px;height:38px;background:var(--primary);border-radius:50%;
                                    display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.9rem">
                            <?= strtoupper($name[0]) ?>
                        </div>
                        <div>
                            <div style="font-weight:600;font-size:.9rem"><?= $name ?></div>
                            <div style="color:var(--text-muted);font-size:.8rem"><?= $role ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
 
<!-- App Download CTA -->
<section class="py-5 app-cta-section">
    <div class="container text-center">
        <h2 class="section-title app-cta-title mb-3">Download Our <span>App</span></h2>
        <p class="app-cta-subtitle" style="margin-bottom:2rem">Book tickets, track buses, and manage your trips on the go.</p>
        <div class="d-flex gap-3 justify-content-center flex-wrap">
            <a href="#" class="btn-primary-red">
                <i class="fab fa-google-play"></i> Google Play
            </a>
            <a href="#" class="btn-outline-red">
                <i class="fab fa-apple"></i> App Store
            </a>
        </div>
    </div>
</section>
 
<?php require_once 'includes/footer.php'; ?>

<style>
.app-cta-section {
    background: linear-gradient(135deg, var(--dark-2), #f5e6e6);
}
.app-cta-title { color: #111827; }
.app-cta-subtitle { color: #6b7280; }
body.dark-theme .app-cta-section {
    background: linear-gradient(135deg, #141414, #1a0505);
}
body.dark-theme .app-cta-title { color: #ffffff; }
body.dark-theme .app-cta-subtitle { color: #d1d5db; }
</style>
 
</div><!-- /rbt-site-content -->
 
<script src="<?= APP_URL ?>/assets/js/loading.js"></script>