<?php
$pageTitle = 'Routes';
require_once 'includes/config.php';
require_once 'includes/session.php';

$routes = $pdo->query("
    SELECT r.*, s1.name AS from_name, s2.name AS to_name,
           COUNT(b.id) AS bus_count
    FROM routes r
    JOIN stations s1 ON r.from_station_id = s1.id
    JOIN stations s2 ON r.to_station_id = s2.id
    LEFT JOIN buses b ON b.route_id = r.id AND b.status IN ('active','on_route')
    WHERE r.status = 'active'
    GROUP BY r.id
    ORDER BY r.route_number
")->fetchAll();

require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<div class="container py-5" style="position:relative;z-index:1">
    <div class="text-center mb-5">
        <h2 class="section-title">All <span>Routes</span></h2>
        <div class="section-divider mx-auto"></div>
        <p class="section-subtitle"><?= count($routes) ?> active routes across Karachi</p>
    </div>

    <div class="row g-4">
        <?php foreach ($routes as $r): ?>
        <div class="col-md-6 col-lg-4">
            <div class="route-card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="route-badge"><?= htmlspecialchars($r['route_number']) ?></span>
                    <strong style="color:var(--primary);font-size:1.1rem"><?= formatCurrency($r['base_fare']) ?></strong>
                </div>
                <h6 style="font-weight:700;margin-bottom:1rem"><?= htmlspecialchars($r['name']) ?></h6>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="fas fa-circle" style="color:var(--success);font-size:.5rem"></i>
                    <span style="font-size:.9rem"><?= htmlspecialchars($r['from_name']) ?></span>
                </div>
                <div style="width:2px;height:16px;background:var(--glass-border);margin-left:4px"></div>
                <div class="d-flex align-items-center gap-2 mb-3">
                    <i class="fas fa-map-marker-alt" style="color:var(--primary);font-size:.7rem"></i>
                    <span style="font-size:.9rem"><?= htmlspecialchars($r['to_name']) ?></span>
                </div>
                <div class="d-flex gap-3 mb-3" style="font-size:.82rem;color:var(--text-muted)">
                    <span><i class="fas fa-road me-1"></i><?= $r['distance_km'] ?> km</span>
                    <span><i class="fas fa-clock me-1"></i><?= $r['duration_minutes'] ?> min</span>
                    <span><i class="fas fa-bus me-1"></i><?= $r['bus_count'] ?> buses</span>
                </div>
                <a href="booking.php?route=<?= $r['id'] ?>" class="btn-primary-red w-100" style="justify-content:center">
                    <i class="fas fa-ticket-alt"></i> Book This Route
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
