<?php
$pageTitle = 'Services';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<!-- ═══════════════════════════════════════
     SERVICES PAGE HERO HEADER
     ═══════════════════════════════════════ -->
<section class="svc-hero">

    <!-- Background blobs -->
    <div class="svc-blob svc-blob-1"></div>
    <div class="svc-blob svc-blob-2"></div>

    <!-- Grid overlay -->
    <div class="svc-grid"></div>

    <div class="container position-relative" style="z-index:2">
        <div class="row justify-content-center text-center">
            <div class="col-lg-8">

                <!-- Badge -->
                <div class="svc-badge fade-in">
                    <i class="fas fa-stars me-2"></i> Premium Services
                </div>

                <!-- Heading -->
                <h1 class="svc-title fade-in">
                    Everything You Need<br>
                    for <span>Smart Travel</span>
                </h1>

                <!-- Subtitle -->
                <p class="svc-subtitle fade-in">
                    KarachiRedBus offers a complete suite of modern transport services —
                    from real-time GPS tracking to online booking, AC buses, and 24/7 support.
                </p>

                <!-- Buttons -->
                <div class="d-flex gap-3 justify-content-center flex-wrap fade-in">
                    <a href="booking.php" class="btn-primary-red">
                        <i class="fas fa-ticket-alt"></i> Book a Ticket
                    </a>
                    <a href="contact.php" class="btn-outline-red">
                        <i class="fas fa-headset"></i> Contact Us
                    </a>
                </div>

                <!-- Stats row -->
                <div class="svc-stats fade-in">
                    <div class="svc-stat-item">
                        <strong>50+</strong>
                        <span>Active Buses</span>
                    </div>
                    <div class="svc-stat-divider"></div>
                    <div class="svc-stat-item">
                        <strong>20+</strong>
                        <span>Routes</span>
                    </div>
                    <div class="svc-stat-divider"></div>
                    <div class="svc-stat-item">
                        <strong>24/7</strong>
                        <span>Support</span>
                    </div>
                    <div class="svc-stat-divider"></div>
                    <div class="svc-stat-item">
                        <strong>5★</strong>
                        <span>Rated Service</span>
                    </div>
                </div>

            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════
     SERVICES GRID
     ═══════════════════════════════════════ -->
<section class="py-5" style="background:#F8FAFC">
    <div class="container">

        <div class="text-center mb-5">
            <h2 class="section-title">Our <span>Services</span></h2>
            <div class="section-divider mx-auto"></div>
            <p class="section-subtitle">Everything we offer to make your journey seamless</p>
        </div>

        <div class="row g-4">

            <?php
            $services = [
                [
                    'fas fa-map-marker-alt',
                    'Live GPS Tracking',
                    'Track your bus in real-time on Google Maps. Know exactly where your bus is and get accurate arrival time estimates.',
                    ['Real-time location', 'Accurate ETA', 'Google Maps integration'],
                    'red'
                ],
                [
                    'fas fa-ticket-alt',
                    'Online Ticket Booking',
                    'Book your seat in seconds from anywhere. Choose your route, pick your seat, and get a QR-code ticket instantly.',
                    ['4-step booking', 'Seat selection', 'Instant QR ticket'],
                    'blue'
                ],
                [
                    'fas fa-snowflake',
                    'AC Bus Service',
                    'Travel in comfort with our fully air-conditioned buses. Clean, modern interiors with comfortable seating.',
                    ['Full AC', 'Clean interiors', 'Comfortable seats'],
                    'cyan'
                ],
                [
                    'fas fa-credit-card',
                    'Multiple Payments',
                    'Pay your way — Cash, Card, JazzCash, or EasyPaisa. Fast, secure, and convenient payment options.',
                    ['JazzCash', 'EasyPaisa', 'Card & Cash'],
                    'green'
                ],
                [
                    'fas fa-shield-alt',
                    'Safe & Secure',
                    'All buses are GPS monitored with trained, verified professional drivers. Your safety is our top priority.',
                    ['GPS monitored', 'Verified drivers', 'Safety first'],
                    'orange'
                ],
                [
                    'fas fa-headset',
                    '24/7 Customer Support',
                    'Round-the-clock customer support for all your queries, complaints, and assistance needs.',
                    ['24/7 availability', 'Quick response', 'Multi-channel support'],
                    'purple'
                ],
                [
                    'fas fa-route',
                    'City-Wide Routes',
                    'Extensive network covering all major areas of Karachi — from Saddar to Gulshan, Clifton to Korangi.',
                    ['All major areas', 'Frequent stops', 'Express routes'],
                    'red'
                ],
                [
                    'fas fa-moon',
                    'Night Service',
                    'Safe and reliable night bus service running till late hours so you never get stranded in the city.',
                    ['Late night runs', 'Safe routes', 'Regular schedule'],
                    'blue'
                ],
                [
                    'fas fa-bus',
                    'Charter Bus',
                    'Book an entire bus for your group, event, school trip, or corporate outing at competitive rates.',
                    ['Group bookings', 'Events & trips', 'Custom routes'],
                    'green'
                ],
            ];

            $colorMap = [
                'red'    => ['bg' => 'rgba(239,68,68,0.1)',   'color' => '#EF4444'],
                'blue'   => ['bg' => 'rgba(37,99,235,0.1)',   'color' => '#2563EB'],
                'cyan'   => ['bg' => 'rgba(6,182,212,0.1)',   'color' => '#06B6D4'],
                'green'  => ['bg' => 'rgba(22,163,74,0.1)',   'color' => '#16A34A'],
                'orange' => ['bg' => 'rgba(234,88,12,0.1)',   'color' => '#EA580C'],
                'purple' => ['bg' => 'rgba(124,58,237,0.1)',  'color' => '#7C3AED'],
            ];

            foreach ($services as [$icon, $title, $desc, $features, $colorKey]):
                $c = $colorMap[$colorKey];
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="svc-card glass-card h-100">
                    <div class="svc-card-icon" style="background:<?= $c['bg'] ?>;color:<?= $c['color'] ?>">
                        <i class="<?= $icon ?>"></i>
                    </div>
                    <h5 class="svc-card-title"><?= $title ?></h5>
                    <p class="svc-card-desc"><?= $desc ?></p>
                    <ul class="svc-feature-list">
                        <?php foreach ($features as $f): ?>
                        <li style="color:<?= $c['color'] ?>">
                            <i class="fas fa-check-circle me-2"></i><?= $f ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <?php endforeach; ?>

        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════
     WHY CHOOSE US
     ═══════════════════════════════════════ -->
<section class="py-5" style="background:#fff">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title">Why <span>Choose Us?</span></h2>
            <div class="section-divider mx-auto"></div>
        </div>
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <?php
                $whys = [
                    ['fas fa-bolt',        '#EF4444', 'Fastest Booking',    'Book your ticket in under 60 seconds from any device.'],
                    ['fas fa-map',         '#2563EB', 'Live Tracking',      'Know exactly where your bus is at all times.'],
                    ['fas fa-star',        '#D97706', 'Top Rated',          'Consistently rated 5 stars by thousands of daily riders.'],
                    ['fas fa-lock',        '#16A34A', '100% Secure',        'Your data and payments are fully encrypted and safe.'],
                ];
                foreach ($whys as [$icon, $color, $title, $desc]):
                ?>
                <div class="svc-why-item glass-card mb-3">
                    <div class="svc-why-icon" style="background:<?= $color ?>20;color:<?= $color ?>">
                        <i class="<?= $icon ?>"></i>
                    </div>
                    <div>
                        <h6 class="svc-why-title"><?= $title ?></h6>
                        <p class="svc-why-desc"><?= $desc ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="col-lg-6">
                <div class="svc-cta-card glass-card text-center">
                    <div class="svc-cta-icon">
                        <i class="fas fa-bus"></i>
                    </div>
                    <h3 class="svc-cta-title">Ready to Ride?</h3>
                    <p class="svc-cta-desc">
                        Join thousands of daily commuters who trust KarachiRedBus for safe, comfortable, and on-time travel across Karachi.
                    </p>
                    <div class="d-flex gap-3 justify-content-center flex-wrap mt-4">
                        <a href="booking.php" class="btn-primary-red">
                            <i class="fas fa-ticket-alt"></i> Book Now
                        </a>
                        <a href="routes.php" class="btn-outline-red">
                            <i class="fas fa-route"></i> View Routes
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════
     PAGE-SPECIFIC STYLES
     ═══════════════════════════════════════ -->
<style>
/* ── Hero ── */
.svc-hero {
    position: relative;
    overflow: hidden;
    background: linear-gradient(160deg, #fff 0%, #FFF5F5 60%, #F8FAFC 100%);
    padding: 100px 0 80px;
}
.svc-grid {
    position: absolute; inset: 0;
    background-image:
        linear-gradient(rgba(239,68,68,0.04) 1px, transparent 1px),
        linear-gradient(90deg, rgba(239,68,68,0.04) 1px, transparent 1px);
    background-size: 48px 48px;
    pointer-events: none;
}
.svc-blob {
    position: absolute;
    border-radius: 50%;
    filter: blur(80px);
    pointer-events: none;
}
.svc-blob-1 {
    width: 500px; height: 500px;
    background: radial-gradient(circle, rgba(239,68,68,0.12) 0%, transparent 70%);
    top: -150px; right: -100px;
}
.svc-blob-2 {
    width: 400px; height: 400px;
    background: radial-gradient(circle, rgba(37,99,235,0.07) 0%, transparent 70%);
    bottom: -100px; left: -80px;
}

/* Badge */
.svc-badge {
    display: inline-flex;
    align-items: center;
    background: rgba(239,68,68,0.08);
    color: #EF4444;
    border: 1px solid rgba(239,68,68,0.2);
    padding: 6px 18px;
    border-radius: 50px;
    font-size: 0.82rem;
    font-weight: 600;
    margin-bottom: 1.5rem;
    letter-spacing: 0.3px;
}

/* Title */
.svc-title {
    font-size: clamp(2rem, 5vw, 3.4rem);
    font-weight: 900;
    line-height: 1.15;
    color: #111827;
    margin-bottom: 1.2rem;
}
.svc-title span {
    background: linear-gradient(135deg, #EF4444, #FF6B3D);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

/* Subtitle */
.svc-subtitle {
    font-size: 1.05rem;
    color: #6B7280;
    max-width: 580px;
    margin: 0 auto 2rem;
    line-height: 1.7;
}

/* Stats row */
.svc-stats {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0;
    margin-top: 2.5rem;
    background: rgba(255,255,255,0.85);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(0,0,0,0.07);
    border-radius: 16px;
    padding: 1.2rem 2rem;
    box-shadow: 0 8px 32px rgba(0,0,0,0.06);
    flex-wrap: wrap;
    gap: 0;
}
.svc-stat-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 0 2rem;
}
.svc-stat-item strong {
    font-size: 1.6rem;
    font-weight: 800;
    color: #EF4444;
    line-height: 1;
}
.svc-stat-item span {
    font-size: 0.78rem;
    color: #6B7280;
    margin-top: 3px;
}
.svc-stat-divider {
    width: 1px;
    height: 36px;
    background: #E5E7EB;
}

/* ── Service Cards ── */
.svc-card {
    padding: 2rem;
    border-radius: 20px;
    transition: all 0.35s ease;
}
.svc-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 0 20px 50px rgba(239,68,68,0.12);
    border-color: rgba(239,68,68,0.2);
}
.svc-card-icon {
    width: 60px; height: 60px;
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.4rem;
    margin-bottom: 1.2rem;
    transition: transform 0.3s ease;
}
.svc-card:hover .svc-card-icon {
    transform: rotate(-6deg) scale(1.1);
}
.svc-card-title {
    font-size: 1.05rem;
    font-weight: 700;
    color: #111827;
    margin-bottom: 0.6rem;
}
.svc-card-desc {
    font-size: 0.88rem;
    color: #6B7280;
    line-height: 1.65;
    margin-bottom: 1rem;
}
.svc-feature-list {
    list-style: none;
    padding: 0; margin: 0;
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.svc-feature-list li {
    font-size: 0.82rem;
    font-weight: 500;
}

/* ── Why Choose Us ── */
.svc-why-item {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    padding: 1.2rem 1.4rem;
    border-radius: 14px;
}
.svc-why-icon {
    width: 46px; height: 46px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.1rem;
    flex-shrink: 0;
}
.svc-why-title {
    font-weight: 700;
    color: #111827;
    margin-bottom: 2px;
    font-size: 0.95rem;
}
.svc-why-desc {
    font-size: 0.84rem;
    color: #6B7280;
    margin: 0;
}

/* ── CTA Card ── */
.svc-cta-card {
    padding: 3rem 2rem;
    border-radius: 24px;
    background: linear-gradient(135deg, #fff 0%, #FFF5F5 100%);
    border: 1px solid rgba(239,68,68,0.12);
}
.svc-cta-icon {
    width: 72px; height: 72px;
    background: linear-gradient(135deg, #EF4444, #FF6B3D);
    border-radius: 18px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.8rem;
    color: #fff;
    margin: 0 auto 1.5rem;
    box-shadow: 0 8px 24px rgba(239,68,68,0.3);
}
.svc-cta-title {
    font-size: 1.6rem;
    font-weight: 800;
    color: #111827;
    margin-bottom: 0.8rem;
}
.svc-cta-desc {
    color: #6B7280;
    font-size: 0.92rem;
    line-height: 1.7;
    max-width: 360px;
    margin: 0 auto;
}

/* ── Responsive ── */
@media (max-width: 768px) {
    .svc-hero { padding: 70px 0 50px; }
    .svc-stats { gap: 8px; padding: 1rem; }
    .svc-stat-item { padding: 0 1rem; }
    .svc-stat-divider { display: none; }
}
</style>

<?php require_once 'includes/footer.php'; ?>
