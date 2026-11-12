<?php
$pageTitle = 'Bus Alerts';
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Invalid request token. Reload the page and try again.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $type = $_POST['type'] ?? 'info';
        $alertDate = $_POST['alert_date'] ?? '';
        if (!in_array($type, ['cancelled', 'special', 'delay', 'info'], true)
            || !DateTime::createFromFormat('Y-m-d', $alertDate)) {
            http_response_code(400);
            exit('Invalid alert type or date.');
        }
        $stmt = $pdo->prepare("INSERT INTO bus_alerts (title, message, type, alert_date) VALUES (?,?,?,?)");
        $stmt->execute([
            sanitize($_POST['title']),
            sanitize($_POST['message']),
            $type,
            $alertDate
        ]);
    } elseif ($action === 'toggle') {
        $pdo->prepare("UPDATE bus_alerts SET is_active = NOT is_active WHERE id=?")->execute([(int)$_POST['id']]);
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM bus_alerts WHERE id=?")->execute([(int)$_POST['id']]);
    }
    header('Location: alerts.php'); exit;
}

$alerts = $pdo->query("SELECT * FROM bus_alerts ORDER BY alert_date DESC, id DESC")->fetchAll();
require_once '../includes/header.php';
require_once '../includes/sidebar.php';
?>
<div class="admin-content">
<div class="container-fluid py-4">

<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h4 class="fw-800 mb-0">🔔 Bus Alerts</h4>
        <p class="text-muted small mb-0">Passengers ko navbar mein alerts dikhayein</p>
    </div>
    <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#addModal">
        <i class="bi bi-plus-lg"></i> New Alert
    </button>
</div>

<?php if (empty($alerts)): ?>
<div class="text-center py-5 text-muted">
    <i class="bi bi-bell-slash" style="font-size:3rem;opacity:.3"></i>
    <p class="mt-3">Koi alert nahi. "New Alert" se add karein.</p>
</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-hover align-middle">
    <thead class="table-light">
        <tr><th>Type</th><th>Title</th><th>Message</th><th>Date</th><th>Status</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php foreach ($alerts as $a):
        $typeMap = [
            'cancelled' => ['danger',  '🚫 Cancelled'],
            'special'   => ['success', '🎉 Special'],
            'delay'     => ['warning', '⏰ Delay'],
            'info'      => ['info',    'ℹ️ Info'],
        ];
        [$cls, $label] = $typeMap[$a['type']] ?? ['secondary','Info'];
    ?>
    <tr>
        <td><span class="badge bg-<?= $cls ?>"><?= $label ?></span></td>
        <td class="fw-600"><?= htmlspecialchars($a['title']) ?></td>
        <td class="text-muted small" style="max-width:280px"><?= htmlspecialchars($a['message']) ?></td>
        <td><?= date('d M Y', strtotime($a['alert_date'])) ?></td>
        <td>
            <form method="POST" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= $a['id'] ?>">
                <button class="btn btn-sm <?= $a['is_active'] ? 'btn-success' : 'btn-secondary' ?>">
                    <?= $a['is_active'] ? '✅ Active' : '⏸ Inactive' ?>
                </button>
            </form>
        </td>
        <td>
            <form method="POST" class="d-inline" onsubmit="return confirm('Delete?')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $a['id'] ?>">
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>

</div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1">
<div class="modal-dialog">
<div class="modal-content">
<form method="POST">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRF(), ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" name="action" value="add">
<div class="modal-header">
    <h5 class="modal-title">New Bus Alert</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <div class="mb-3">
        <label class="form-label fw-600">Type</label>
        <select name="type" class="form-select" required>
            <option value="cancelled">🚫 Cancelled — Bus nahi chalegi</option>
            <option value="special">🎉 Special — Khas service</option>
            <option value="delay">⏰ Delay — Deri hogi</option>
            <option value="info">ℹ️ Info — General info</option>
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label fw-600">Title</label>
        <input type="text" name="title" class="form-control" placeholder="e.g. Eid Special Service" required maxlength="200">
    </div>
    <div class="mb-3">
        <label class="form-label fw-600">Message</label>
        <textarea name="message" class="form-control" rows="3" placeholder="Detail mein batayein..." required></textarea>
    </div>
    <div class="mb-3">
        <label class="form-label fw-600">Alert Date</label>
        <input type="date" name="alert_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
    <button type="submit" class="btn btn-danger">Add Alert</button>
</div>
</form>
</div>
</div>
</div>

<?php require_once '../includes/footer.php'; ?>
