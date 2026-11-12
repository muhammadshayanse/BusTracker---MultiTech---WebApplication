<?php
$pageTitle = 'About Us';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<style>
/* ── About Page Styles ── */
.about-hero {
    min-height: 420px;
    display: flex; align-items: center;
    position: relative; overflow: hidden;
    background: linear-gradient(135deg, #fff 0%, #FFF5F5 50%, #FFF0F0 100%);
}
.about-hero::before {
    content: '';
    position: absolute; inset: 0;
    background-image:
        linear-gradient(rgba(239,68,68,0.05) 1px, transparent 1px),
        linear-gradient(90deg, rgba(239,68,68,0.05) 1px, transparent 1px);
    background-size: 40px 40px;
}
.about-hero::after {
    content: '';
    position: absolute; top: -100px; right: -100px;
    width: 500px; height: 500px;
    background: radial-gradient(circle, rgba(239,68,68,0.08) 0%, transparent 70%);
    pointer-events: none;
}
.feature-icon-box {
    width: 64px; height: 64px;
    background: rgba(239,68,68,0.08);
    border-radius: 16px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.6rem; color: var(--primary);
    margin-bottom: 1rem;
    transition: var(--transition);
}
.feature-card:hover .feature-icon-box {
    background: var(--primary);
    color: #fff;
    transform: scale(1.1) rotate(-5deg);
}
.feature-card {
    background: #fff;
    border: 1px solid var(--glass-border);
    border-radius: 20px;
    padding: 2rem;
    transition: var(--transition);
    box-shadow: 0 2px 16px rgba(0,0,0,0.05);
    height: 100%;
}
.feature-card:hover {
    border-color: rgba(239,68,68,0.25);
    transform: translateY(-6px);
    box-shadow: 0 12px 40px rgba(239,68,68,0.12);
}
.stat-big {
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    border-radius: 20px;
    padding: 2.5rem 1.5rem;
    text-align: center;
    color: #fff;
    position: relative; overflow: hidden;
}
.stat-big::before {
    content: '';
    position: absolute; top: -30px; right: -30px;
    width: 120px; height: 120px;
    background: rgba(255,255,255,0.08);
    border-radius: 50%;
}
.stat-big-num {
    font-size: 2.8rem; font-weight: 900; line-height: 1;
    display: block;
}
.stat-big-label {
    font-size: .9rem; opacity: .85; margin-top: 6px;
}
.team-card {
    background: #fff;
    border: 1px solid var(--glass-border);
    border-radius: 20px;
    padding: 2rem;
    text-align: center;
    transition: var(--transition);
    box-shadow: 0 2px 16px rgba(0,0,0,0.05);
}
.team-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 12px 40px rgba(239,68,68,0.12);
    border-color: rgba(239,68,68,0.2);
}
.team-avatar {
    width: 90px; height: 90px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    display: flex; align-items: center; justify-content: center;
    font-size: 2rem; font-weight: 800; color: #fff;
    margin: 0 auto 1rem;
    box-shadow: 0 6px 20px rgba(239,68,68,0.3);
}
.timeline-item {
    display: flex; gap: 1.5rem;
    margin-bottom: 2rem;
    position: relative;
}
.timeline-dot {
    width: 44px; height: 44px; flex-shrink: 0;
    background: rgba(239,68,68,0.1);
    border: 2px solid rgba(239,68,68,0.3);
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    color: var(--primary); font-size: 1rem;
    position: relative; z-index: 1;
}
.timeline-item:not(:last-child) .timeline-dot::after {
    content: '';
    position: absolute; top: 44px; left: 50%;
    transform: translateX(-50%);
    width: 2px; height: calc(100% + 1rem);
    background: rgba(239,68,68,0.15);
}
.cta-section {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    border-radius: 24px;
    padding: 4rem 2rem;
    text-align: center;
    position: relative; overflow: hidden;
}
.cta-section::before {
    content: '';
    position: absolute; top: -60px; left: -60px;
    width: 200px; height: 200px;
    background: rgba(255,255,255,0.06);
    border-radius: 50%;
}
.cta-section::after {
    content: '';
    position: absolute; bottom: -80px; right: -80px;
    width: 250px; height: 250px;
    background: rgba(255,255,255,0.06);
    border-radius: 50%;
}
/* Scroll reveal */
.reveal { opacity: 0; transform: translateY(30px); transition: opacity .6s ease, transform .6s ease; }
.reveal.visible { opacity: 1; transform: translateY(0); }
</style>

<!-- ── Hero ── -->
<section class="about-hero">
    <div class="container position-relative" style="z-index:1">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <span class="route-badge mb-3 d-inline-block">
                    <i class="fas fa-bus me-1"></i> Est. 2020 · Karachi, Pakistan
                </span>
                <h1 class="hero-title">
                    About <span class="highlight">KarachiRedBus</span>
                </h1>
                <p class="hero-subtitle">
                    Smart Bus Tracking Solution for Safe and Reliable Public Transport across Karachi's bustling streets.
                </p>
                <div class="d-flex gap-3 flex-wrap">
                    <a href="tracking.php" class="btn-primary-red">
                        <i class="fas fa-map-marker-alt"></i> Track Your Bus
                    </a>
                    <a href="contact.php" class="btn-outline-red">
                        <i class="fas fa-envelope"></i> Contact Us
                    </a>
                </div>
            </div>
            <div class="col-lg-5 d-none d-lg-block">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
                    <?php
                    $heroStats = [
                        ['150+','Active Buses','fas fa-bus'],
                        ['20K+','Daily Passengers','fas fa-users'],
                        ['99%','Tracking Accuracy','fas fa-satellite-dish'],
                        ['24/7','Support','fas fa-headset'],
                    ];
                    foreach ($heroStats as [$num, $label, $icon]):
                    ?>
                    <div style="background:#fff;border:1px solid #E5E7EB;border-radius:16px;padding:1.5rem;text-align:center;box-shadow:0 2px 12px rgba(0,0,0,0.05)">
                        <i class="<?= $icon ?>" style="color:var(--primary);font-size:1.5rem;margin-bottom:.5rem;display:block"></i>
                        <div style="font-size:1.6rem;font-weight:900;color:var(--text)"><?= $num ?></div>
                        <div style="font-size:.8rem;color:var(--text-muted)"><?= $label ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── Company Story ── -->
<section class="py-5" style="background:#F8FAFC">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-5 reveal">
                <div style="background:#fff;border-radius:24px;padding:2.5rem;border:1px solid #E5E7EB;box-shadow:0 4px 24px rgba(0,0,0,0.06)">
                    <div class="timeline-item">
                        <div class="timeline-dot"><i class="fas fa-flag"></i></div>
                        <div>
                            <div style="font-weight:700;margin-bottom:4px">2020 — Founded</div>
                            <div style="color:var(--text-muted);font-size:.9rem">KarachiRedBus launched with 10 buses on the Saddar–Gulshan route.</div>
                        </div>
                    </div>
                    <div class="timeline-item">
                        <div class="timeline-dot"><i class="fas fa-satellite-dish"></i></div>
                        <div>
                            <div style="font-weight:700;margin-bottom:4px">2021 — GPS Integration</div>
                            <div style="color:var(--text-muted);font-size:.9rem">Real-time GPS tracking deployed across all buses.</div>
                        </div>
                    </div>
                    <div class="timeline-item">
                        <div class="timeline-dot"><i class="fas fa-mobile-alt"></i></div>
                        <div>
                            <div style="font-weight:700;margin-bottom:4px">2022 — Online Booking</div>
                            <div style="color:var(--text-muted);font-size:.9rem">Launched digital ticketing with JazzCash & EasyPaisa support.</div>
                        </div>
                    </div>
                    <div class="timeline-item">
                        <div class="timeline-dot"><i class="fas fa-trophy"></i></div>
                        <div>
                            <div style="font-weight:700;margin-bottom:4px">2024 — 150+ Buses</div>
                            <div style="color:var(--text-muted);font-size:.9rem">Expanded to 42 routes serving 20,000+ daily passengers.</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-7 reveal">
                <span class="route-badge mb-3 d-inline-block">Our Story</span>
                <h2 class="section-title">Built for <span>Karachi</span></h2>
                <div class="section-divider"></div>
                <p style="color:var(--text-muted);line-height:1.8;margin-bottom:1rem">
                    KarachiRedBus was born from a simple idea: make public transport in Karachi smarter, safer, and more reliable. We saw millions of commuters struggling with unpredictable bus timings and no way to track their ride.
                </p>
                <p style="color:var(--text-muted);line-height:1.8;margin-bottom:1.5rem">
                    Today, we operate 150+ GPS-equipped buses across 42 routes, serving over 20,000 passengers daily. Our technology platform provides real-time tracking, online booking, and live ETA predictions — all in one place.
                </p>
                <div class="d-flex gap-4">
                    <div>
                        <div style="font-size:1.8rem;font-weight:900;color:var(--primary)">42</div>
                        <div style="color:var(--text-muted);font-size:.85rem">Active Routes</div>
                    </div>
                    <div>
                        <div style="font-size:1.8rem;font-weight:900;color:var(--primary)">110+</div>
                        <div style="color:var(--text-muted);font-size:.85rem">Professional Drivers</div>
                    </div>
                    <div>
                        <div style="font-size:1.8rem;font-weight:900;color:var(--primary)">4.8★</div>
                        <div style="color:var(--text-muted);font-size:.85rem">Average Rating</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── Mission & Vision ── -->
<section class="py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-6 reveal">
                <div style="background:linear-gradient(135deg,#FFF5F5,#fff);border:1px solid rgba(239,68,68,0.15);border-radius:24px;padding:2.5rem;height:100%">
                    <div style="width:56px;height:56px;background:rgba(239,68,68,0.1);border-radius:14px;display:flex;align-items:center;justify-content:center;margin-bottom:1.5rem">
                        <i class="fas fa-bullseye" style="color:var(--primary);font-size:1.4rem"></i>
                    </div>
                    <h3 style="font-weight:800;margin-bottom:1rem">Our <span style="color:var(--primary)">Mission</span></h3>
                    <p style="color:var(--text-muted);line-height:1.8">
                        To provide Karachi's citizens with a safe, affordable, and technologically advanced public transport experience. We are committed to reducing traffic congestion, lowering carbon emissions, and making every commute predictable and comfortable.
                    </p>
                </div>
            </div>
            <div class="col-md-6 reveal">
                <div style="background:linear-gradient(135deg,#F0FFF4,#fff);border:1px solid rgba(22,163,74,0.15);border-radius:24px;padding:2.5rem;height:100%">
                    <div style="width:56px;height:56px;background:rgba(22,163,74,0.1);border-radius:14px;display:flex;align-items:center;justify-content:center;margin-bottom:1.5rem">
                        <i class="fas fa-eye" style="color:var(--success);font-size:1.4rem"></i>
                    </div>
                    <h3 style="font-weight:800;margin-bottom:1rem">Our <span style="color:var(--success)">Vision</span></h3>
                    <p style="color:var(--text-muted);line-height:1.8">
                        To become Pakistan's leading smart public transport network — a model for other cities to follow. We envision a future where every citizen can travel across Karachi with confidence, knowing exactly when their bus will arrive.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── Features ── -->
<section class="py-5" style="background:#F8FAFC">
    <div class="container">
        <div class="text-center mb-5 reveal">
            <span class="route-badge mb-3 d-inline-block">What We Offer</span>
            <h2 class="section-title">Our <span>Features</span></h2>
            <div class="section-divider mx-auto"></div>
            <p class="section-subtitle">Everything you need for a seamless commute experience</p>
        </div>
        <div class="row g-4">
            <?php
            $features = [
                ['fas fa-satellite-dish', 'Live GPS Tracking',    'Track any bus in real-time on an interactive map with pinpoint accuracy.'],
                ['fas fa-map-marker-alt', 'Real-Time Location',   'See exact bus positions updated every 3 seconds on Google Maps.'],
                ['fas fa-clock',          'ETA Prediction',       'AI-powered arrival time estimates based on traffic and route data.'],
                ['fas fa-route',          'Route Management',     '42 optimized routes covering every major area of Karachi.'],
                ['fas fa-id-card',        'Driver Management',    'Verified, trained professional drivers with ratings and reviews.'],
                ['fas fa-tachometer-alt', 'Admin Dashboard',      'Comprehensive control panel for fleet, bookings, and analytics.'],
                ['fas fa-lock',           'Secure Login',         'CSRF-protected, bcrypt-hashed authentication for all users.'],
                ['fas fa-ticket-alt',     'Online Booking',       'Book seats in seconds with QR-code tickets and multiple payment options.'],
            ];
            foreach ($features as [$icon, $title, $desc]):
            ?>
            <div class="col-sm-6 col-lg-3 reveal">
                <div class="feature-card">
                    <div class="feature-icon-box"><i class="<?= $icon ?>"></i></div>
                    <h5 style="font-weight:700;margin-bottom:.5rem"><?= $title ?></h5>
                    <p style="color:var(--text-muted);font-size:.9rem;margin:0"><?= $desc ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ── Statistics ── -->
<section class="py-5">
    <div class="container">
        <div class="text-center mb-5 reveal">
            <span class="route-badge mb-3 d-inline-block">By The Numbers</span>
            <h2 class="section-title">Our <span>Impact</span></h2>
            <div class="section-divider mx-auto"></div>
        </div>
        <div class="row g-4">
            <?php
            $stats = [
                ['150+',   'Active Buses',        'fas fa-bus'],
                ['20,000+','Daily Passengers',    'fas fa-users'],
                ['99%',    'Tracking Accuracy',   'fas fa-satellite-dish'],
                ['24/7',   'Support Available',   'fas fa-headset'],
                ['42',     'Routes Covered',      'fas fa-route'],
                ['110+',   'Professional Drivers','fas fa-id-card'],
                ['4.8★',   'Average Rating',      'fas fa-star'],
                ['5M+',    'Trips Completed',     'fas fa-check-circle'],
            ];
            foreach ($stats as [$num, $label, $icon]):
            ?>
            <div class="col-6 col-md-3 reveal">
                <div class="stat-big">
                    <i class="<?= $icon ?>" style="font-size:1.8rem;opacity:.7;margin-bottom:.5rem;display:block"></i>
                    <span class="stat-big-num"><?= $num ?></span>
                    <div class="stat-big-label"><?= $label ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ── Why Choose Us ── -->
<section class="py-5" style="background:#F8FAFC">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6 reveal">
                <span class="route-badge mb-3 d-inline-block">Why KarachiRedBus</span>
                <h2 class="section-title">Why <span>Choose Us?</span></h2>
                <div class="section-divider"></div>
                <?php
                $reasons = [
                    ['fas fa-shield-alt',    'Safety First',         'All buses GPS-monitored with emergency alert systems.'],
                    ['fas fa-bolt',          'Real-Time Updates',    'Live tracking refreshed every 3 seconds — no guessing.'],
                    ['fas fa-wallet',        'Affordable Fares',     'Competitive pricing with multiple payment methods.'],
                    ['fas fa-leaf',          'Eco-Friendly',         'Reducing private vehicle usage and carbon footprint.'],
                ];
                foreach ($reasons as [$icon, $title, $desc]):
                ?>
                <div class="d-flex gap-3 mb-3 p-3" style="background:#fff;border-radius:12px;border:1px solid #E5E7EB">
                    <div style="width:42px;height:42px;background:rgba(239,68,68,0.1);border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                        <i class="<?= $icon ?>" style="color:var(--primary)"></i>
                    </div>
                    <div>
                        <div style="font-weight:700;margin-bottom:2px"><?= $title ?></div>
                        <div style="color:var(--text-muted);font-size:.88rem"><?= $desc ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="col-lg-6 reveal">
                <div style="background:#fff;border-radius:24px;padding:2.5rem;border:1px solid #E5E7EB;box-shadow:0 4px 24px rgba(0,0,0,0.06)">
                    <h5 style="font-weight:700;margin-bottom:1.5rem">Customer Satisfaction</h5>
                    <?php
                    $bars = [
                        ['On-Time Arrival',    92],
                        ['Driver Behavior',    96],
                        ['App Experience',     94],
                        ['Value for Money',    89],
                        ['Overall Service',    95],
                    ];
                    foreach ($bars as [$label, $pct]):
                    ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span style="font-size:.9rem;font-weight:600"><?= $label ?></span>
                            <span style="font-size:.9rem;color:var(--primary);font-weight:700"><?= $pct ?>%</span>
                        </div>
                        <div style="background:#F1F5F9;border-radius:6px;height:8px;overflow:hidden">
                            <div style="width:<?= $pct ?>%;height:100%;background:linear-gradient(90deg,var(--primary),var(--primary-dark));border-radius:6px;transition:width 1.5s ease" class="progress-bar-anim" data-width="<?= $pct ?>"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ── Team ── -->
<section class="py-5">
    <div class="container">
        <div class="text-center mb-5 reveal">
            <span class="route-badge mb-3 d-inline-block">The People</span>
            <h2 class="section-title">Meet Our <span>Team</span></h2>
            <div class="section-divider mx-auto"></div>
            <p class="section-subtitle">Dedicated professionals driving Karachi's transport revolution</p>
        </div>
        <div class="row g-4 justify-content-center">
            <?php
            $team = [
                ['A', 'Ahmed Raza',      'Chief Executive Officer',    'Leading KarachiRedBus with 15+ years in transport management.'],
                ['F', 'Fatima Siddiqui', 'Chief Technology Officer',   'Architecting our GPS and real-time tracking infrastructure.'],
                ['M', 'Muhammad Bilal',  'Head of Operations',         'Ensuring 150+ buses run on schedule every single day.'],
                ['S', 'Sara Khan',       'Customer Experience Lead',   'Making every passenger journey smooth and memorable.'],
                ['Z', 'Zubair Ahmed',    'Fleet Manager',              'Managing maintenance and safety of our entire bus fleet.'],
                ['N', 'Nadia Hussain',   'Finance Director',           'Overseeing revenue, payments, and financial planning.'],
            ];
            foreach ($team as [$initial, $name, $role, $bio]):
            ?>
            <div class="col-sm-6 col-lg-4 reveal">
                <div class="team-card">
                    <div class="team-avatar"><?= $initial ?></div>
                    <h5 style="font-weight:700;margin-bottom:4px"><?= $name ?></h5>
                    <div class="route-badge mb-3"><?= $role ?></div>
                    <p style="color:var(--text-muted);font-size:.88rem;margin:0"><?= $bio ?></p>
                    <div class="d-flex justify-content-center gap-2 mt-3">
                        <a href="#" style="width:32px;height:32px;border-radius:8px;background:#F8FAFC;border:1px solid #E5E7EB;display:flex;align-items:center;justify-content:center;color:var(--text-muted);text-decoration:none;transition:.2s" onmouseover="this.style.background='var(--primary)';this.style.color='#fff'" onmouseout="this.style.background='#F8FAFC';this.style.color='var(--text-muted)'"><i class="fab fa-linkedin-in" style="font-size:.75rem"></i></a>
                        <a href="#" style="width:32px;height:32px;border-radius:8px;background:#F8FAFC;border:1px solid #E5E7EB;display:flex;align-items:center;justify-content:center;color:var(--text-muted);text-decoration:none;transition:.2s" onmouseover="this.style.background='var(--primary)';this.style.color='#fff'" onmouseout="this.style.background='#F8FAFC';this.style.color='var(--text-muted)'"><i class="fab fa-twitter" style="font-size:.75rem"></i></a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ── CTA ── -->
<section class="py-5" style="background:#F8FAFC">
    <div class="container">
        <div class="cta-section reveal">
            <div style="position:relative;z-index:1">
                <h2 style="font-size:2.5rem;font-weight:900;color:#fff;margin-bottom:1rem">
                    Ready to Track Your Bus?
                </h2>
                <p style="color:rgba(255,255,255,.85);font-size:1.1rem;margin-bottom:2rem;max-width:500px;margin-left:auto;margin-right:auto">
                    Join 20,000+ daily passengers who trust KarachiRedBus for their commute.
                </p>
                <div class="d-flex gap-3 justify-content-center flex-wrap">
                    <a href="tracking.php" style="background:#fff;color:var(--primary);padding:14px 32px;border-radius:10px;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:8px;box-shadow:0 4px 20px rgba(0,0,0,0.15);transition:.25s" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
                        <i class="fas fa-map-marker-alt"></i> Track Your Bus
                    </a>
                    <a href="booking.php" style="background:rgba(255,255,255,.15);color:#fff;border:2px solid rgba(255,255,255,.4);padding:14px 32px;border-radius:10px;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:8px;transition:.25s" onmouseover="this.style.background='rgba(255,255,255,.25)'" onmouseout="this.style.background='rgba(255,255,255,.15)'">
                        <i class="fas fa-ticket-alt"></i> Book a Ticket
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>

<script>
// Scroll reveal
const revealEls = document.querySelectorAll('.reveal');
const revealObserver = new IntersectionObserver((entries) => {
    entries.forEach((e, i) => {
        if (e.isIntersecting) {
            setTimeout(() => e.target.classList.add('visible'), i * 80);
            revealObserver.unobserve(e.target);
        }
    });
}, { threshold: 0.1 });
revealEls.forEach(el => revealObserver.observe(el));

// Animate progress bars
const barObserver = new IntersectionObserver((entries) => {
    entries.forEach(e => {
        if (e.isIntersecting) {
            e.target.querySelectorAll('.progress-bar-anim').forEach(bar => {
                bar.style.width = bar.dataset.width + '%';
            });
            barObserver.unobserve(e.target);
        }
    });
}, { threshold: 0.3 });
document.querySelectorAll('.progress-bar-anim').forEach(bar => {
    bar.style.width = '0%';
    barObserver.observe(bar.closest('.col-lg-6'));
});
</script>
