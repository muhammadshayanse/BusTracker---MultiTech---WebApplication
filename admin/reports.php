<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// Revenue by month (last 12 months)
$monthlyRevenue = $pdo->query("
    SELECT DATE_FORMAT(paid_at,'%b %Y') AS month,
           DATE_FORMAT(paid_at,'%Y-%m') AS sort_key,
           SUM(amount) AS total, COUNT(*) AS count
    FROM payments WHERE status='completed' AND paid_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY sort_key, month ORDER BY sort_key
")->fetchAll();

// Revenue by payment method
$paymentMethods = $pdo->query("
    SELECT method, SUM(amount) AS total, COUNT(*) AS count
    FROM payments WHERE status='completed'
    GROUP BY method
")->fetchAll();

// Top routes by bookings
$topRoutes = $pdo->query("
    SELECT r.name, r.route_number, COUNT(bk.id) AS bookings, SUM(bk.fare) AS revenue
    FROM bookings bk JOIN routes r ON bk.route_id = r.id
    WHERE bk.status IN ('confirmed','completed')
    GROUP BY r.id ORDER BY bookings DESC LIMIT 5
")->fetchAll();

// Summary stats
$totalRevenue  = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed'")->fetchColumn();
$totalBookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status IN ('confirmed','completed')")->fetchColumn();
$totalPassengers = $totalBookings;
$avgFare       = $pdo->query("SELECT COALESCE(AVG(fare),0) FROM bookings WHERE status IN ('confirmed','completed')")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button id="sidebarToggle" class="btn p-0 d-lg-none" style="color:var(--text)"><i class="fas fa-bars fa-lg"></i></button>
            <h5 style="margin:0;font-weight:700">Reports & Analytics</h5>
        </div>
        <button onclick="window.print()" class="btn-outline-red" style="padding:8px 16px;font-size:.85rem">
            <i class="fas fa-print"></i> Print Report
        </button>
    </div>
    <div class="admin-page-content">
        <!-- Summary -->
        <div class="row g-4 mb-4">
            <?php
            $summaries = [
                ['Total Revenue',    '₨' . number_format($totalRevenue),    'fas fa-money-bill-wave', 'green'],
                ['Total Bookings',   number_format($totalBookings),          'fas fa-ticket-alt',      'red'],
                ['Total Passengers', number_format($totalPassengers),        'fas fa-users',           'blue'],
                ['Avg. Fare',        '₨' . number_format($avgFare, 0),      'fas fa-calculator',      'yellow'],
            ];
            foreach ($summaries as [$label, $val, $icon, $color]):
            ?>
            <div class="col-6 col-lg-3">
                <div class="dash-stat">
                    <div class="dash-stat-icon <?= $color ?>"><i class="<?= $icon ?>"></i></div>
                    <div>
                        <div class="dash-stat-value" style="font-size:1.4rem"><?= $val ?></div>
                        <div class="dash-stat-label"><?= $label ?></div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="row g-4 mb-4">
            <!-- Monthly Revenue Chart -->
            <div class="col-lg-8">
                <div class="glass-card">
                    <h6 style="font-weight:700;margin-bottom:1.5rem">Monthly Revenue (Last 12 Months)</h6>
                    <canvas id="monthlyChart" height="120"></canvas>
                </div>
            </div>
            <!-- Payment Methods -->
            <div class="col-lg-4">
                <div class="glass-card">
                    <h6 style="font-weight:700;margin-bottom:1.5rem">Payment Methods</h6>
                    <canvas id="paymentChart" height="200"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Routes -->
        <div class="glass-card">
            <h6 style="font-weight:700;margin-bottom:1.5rem">Top Routes by Bookings</h6>
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr><th>#</th><th>Route</th><th>Bookings</th><th>Revenue</th><th>Performance</th></tr>
                    </thead>
                    <tbody>
                        <?php
                        $maxBookings = $topRoutes[0]['bookings'] ?? 1;
                        foreach ($topRoutes as $i => $route):
                        ?>
                        <tr>
                            <td style="color:var(--primary);font-weight:700"><?= $i + 1 ?></td>
                            <td>
                                <div style="font-weight:600"><?= htmlspecialchars($route['name']) ?></div>
                                <div style="color:var(--text-muted);font-size:.8rem"><?= $route['route_number'] ?></div>
                            </td>
                            <td style="font-weight:600"><?= number_format($route['bookings']) ?></td>
                            <td style="color:var(--success);font-weight:600">₨<?= number_format($route['revenue']) ?></td>
                            <td style="width:150px">
                                <div style="background:var(--dark-4);border-radius:4px;height:8px;overflow:hidden">
                                    <div style="width:<?= ($route['bookings'] / $maxBookings * 100) ?>%;height:100%;background:var(--primary);border-radius:4px"></div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($topRoutes)): ?>
                        <tr><td colspan="5" class="text-center" style="color:var(--text-muted);padding:2rem">No data available.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?php require_once '../includes/theme_switcher.php'; ?>
<script>
// Monthly Revenue
new Chart(document.getElementById('monthlyChart').getContext('2d'), {
    type: 'line',
    data: {
        labels: <?= json_encode(array_column($monthlyRevenue, 'month')) ?: '[]' ?>,
        datasets: [{
            label: 'Revenue (PKR)',
            data: <?= json_encode(array_column($monthlyRevenue, 'total')) ?: '[]' ?>,
            borderColor: '#e63946',
            backgroundColor: 'rgba(230,57,70,0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: '#e63946',
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#888' } },
            y: { grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#888' } }
        }
    }
});

// Payment Methods Pie
new Chart(document.getElementById('paymentChart').getContext('2d'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode(array_column($paymentMethods, 'method')) ?: '["No Data"]' ?>,
        datasets: [{
            data: <?= json_encode(array_column($paymentMethods, 'total')) ?: '[1]' ?>,
            backgroundColor: ['#e63946','#2ecc71','#3498db','#f39c12'],
            borderWidth: 0,
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { position: 'bottom', labels: { color: '#888', padding: 15 } }
        }
    }
});
</script>
</body>
</html>
