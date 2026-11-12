<?php
$pageTitle = 'My Profile';
require_once 'includes/config.php';
require_once 'includes/session.php';
require_once 'includes/ticket_helpers.php';
requireLogin();

$userId = $_SESSION['user_id'];
$user   = $pdo->prepare("SELECT * FROM users WHERE id=?");
$user->execute([$userId]);
$user = $user->fetch();

$error = $success = '';

// Update profile
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name    = sanitize($_POST['name']);
        $phone   = sanitize($_POST['phone']);
        $address = sanitize($_POST['address'] ?? '');
        $cnic    = sanitize($_POST['cnic'] ?? '');

        // Handle avatar upload
        $avatar = $user['avatar'] ?? null;
        if (!empty($_FILES['avatar']['name'])) {
            $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','webp']) && $_FILES['avatar']['size'] < 2097152) {
                ensureUploadDirectory('profiles');
                $filename = 'user_' . $userId . '_' . time() . '.' . $ext;
                $targetPath = UPLOAD_PATH . 'profiles/' . $filename;
                if (move_uploaded_file($_FILES['avatar']['tmp_name'], $targetPath)) {
                    $avatar = 'profiles/' . $filename;
                }
            }
        }

        $pdo->prepare("UPDATE users SET name=?,phone=?,address=?,cnic=?,avatar=? WHERE id=?")
            ->execute([$name, $phone, $address, $cnic, $avatar, $userId]);

        $_SESSION['user_name']   = $name;
        $_SESSION['user_avatar'] = $avatar;
        $_SESSION['user_avatar_url'] = getUserAvatarUrl($avatar);
        $success = 'Profile updated successfully!';

        // Refresh user data
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'];
        $new     = $_POST['new_password'];
        $confirm = $_POST['confirm_password'];

        if (!password_verify($current, $user['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")
                ->execute([password_hash($new, PASSWORD_BCRYPT), $userId]);
            $success = 'Password changed successfully!';
        }
    }
}

// Booking history — include departure datetime for cancellation policy
$bookings = $pdo->prepare("
    SELECT bk.*,
           s1.name AS from_name,
           s2.name AS to_name,
           p.method AS payment_method,
           CONCAT(bk.journey_date,' ',bk.departure_time) AS departure_datetime,
           TIMESTAMPDIFF(SECOND, NOW(),
               CONCAT(bk.journey_date,' ',bk.departure_time)) AS seconds_until_departure
    FROM bookings bk
    JOIN routes r  ON bk.route_id = r.id
    JOIN stations s1 ON r.from_station_id = s1.id
    JOIN stations s2 ON r.to_station_id   = s2.id
    LEFT JOIN payments p ON p.booking_id = bk.id
    WHERE bk.user_id = ?
    ORDER BY bk.booked_at DESC LIMIT 20
");
$bookings->execute([$userId]);
$bookings = $bookings->fetchAll();

require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<div class="container py-5" style="position:relative;z-index:1">
    <div class="row g-4">
        <!-- Profile Card -->
        <div class="col-lg-4">
            <div class="glass-card text-center">
                <div style="position:relative;display:inline-block;margin-bottom:1rem">
                    <?php $profileAvatarUrl = getUserAvatarUrl($user['avatar'] ?? null); ?>
                    <?php if ($profileAvatarUrl): ?>
                        <img src="<?= htmlspecialchars($profileAvatarUrl) ?>"
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                             style="width:100px;height:100px;border-radius:50%;object-fit:cover;border:3px solid var(--primary)">
                        <div style="width:100px;height:100px;border-radius:50%;background:var(--primary);
                                    display:none;align-items:center;justify-content:center;
                                    font-size:2.5rem;font-weight:700;margin:0 auto;border:3px solid var(--primary-dark)">
                            <?= strtoupper(substr($user['name'], 0, 1)) ?>
                        </div>
                    <?php else: ?>
                        <div style="width:100px;height:100px;border-radius:50%;background:var(--primary);
                                    display:flex;align-items:center;justify-content:center;
                                    font-size:2.5rem;font-weight:700;margin:0 auto;border:3px solid var(--primary-dark)">
                            <?= strtoupper(substr($user['name'], 0, 1)) ?>
                        </div>
                    <?php endif; ?>
                </div>
                <h5 style="font-weight:700"><?= htmlspecialchars($user['name']) ?></h5>
                <p style="color:var(--text-muted);font-size:.9rem"><?= htmlspecialchars($user['email']) ?></p>
                <span class="badge-active">Active Member</span>

                <div class="mt-4 text-start">
                    <div class="d-flex justify-content-between py-2" style="border-bottom:1px solid var(--glass-border)">
                        <span style="color:var(--text-muted);font-size:.85rem"><i class="fas fa-phone me-2"></i>Phone</span>
                        <span style="font-size:.85rem"><?= htmlspecialchars($user['phone']) ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-2" style="border-bottom:1px solid var(--glass-border)">
                        <span style="color:var(--text-muted);font-size:.85rem"><i class="fas fa-ticket-alt me-2"></i>Bookings</span>
                        <span style="font-size:.85rem;color:var(--primary);font-weight:700"><?= count($bookings) ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-2">
                        <span style="color:var(--text-muted);font-size:.85rem"><i class="fas fa-calendar me-2"></i>Joined</span>
                        <span style="font-size:.85rem"><?= date('M Y', strtotime($user['created_at'])) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="col-lg-8">
            <?php if ($error): ?>
                <div class="alert-custom alert-danger mb-3"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert-custom alert-success mb-3"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div>
            <?php endif; ?>

            <!-- Tab Nav -->
            <div class="d-flex gap-2 mb-4">
                <?php foreach (['profile' => 'Edit Profile', 'password' => 'Change Password', 'bookings' => 'My Bookings'] as $tab => $label): ?>
                <button onclick="showTab('<?= $tab ?>')" id="tab-<?= $tab ?>"
                        class="tab-btn" style="padding:8px 18px;border-radius:8px;border:1px solid var(--glass-border);
                               background:var(--dark-3);color:var(--text-muted);cursor:pointer;font-size:.9rem;transition:.2s">
                    <?= $label ?>
                </button>
                <?php endforeach; ?>
            </div>

            <!-- Edit Profile Tab -->
            <div id="tab-content-profile" class="glass-card">
                <h5 style="font-weight:700;margin-bottom:1.5rem">Edit Profile</h5>
                <form method="POST" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" class="form-control-dark form-control"
                                   value="<?= htmlspecialchars($user['name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control-dark form-control"
                                   value="<?= htmlspecialchars($user['phone']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">CNIC</label>
                            <input type="text" name="cnic" class="form-control-dark form-control"
                                   value="<?= htmlspecialchars($user['cnic'] ?? '') ?>" placeholder="XXXXX-XXXXXXX-X">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Profile Photo</label>
                            <input type="file" name="avatar" class="form-control-dark form-control" accept="image/*">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea name="address" class="form-control-dark form-control" rows="2"><?= htmlspecialchars($user['address'] ?? '') ?></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn-primary-red">
                                <i class="fas fa-save"></i> Save Changes
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Change Password Tab -->
            <div id="tab-content-password" class="glass-card" style="display:none">
                <h5 style="font-weight:700;margin-bottom:1.5rem">Change Password</h5>
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-3">
                        <label class="form-label">Current Password</label>
                        <input type="password" name="current_password" class="form-control-dark form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control-dark form-control" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control-dark form-control" required>
                    </div>
                    <button type="submit" class="btn-primary-red">
                        <i class="fas fa-lock"></i> Update Password
                    </button>
                </form>
            </div>

            <!-- Bookings Tab -->
            <div id="tab-content-bookings" style="display:none">
                <div class="glass-card">
                    <h5 style="font-weight:700;margin-bottom:1.5rem">Booking History</h5>
                    <?php if (empty($bookings)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-ticket-alt" style="font-size:2.5rem;color:var(--text-muted)"></i>
                            <p class="mt-2" style="color:var(--text-muted)">No bookings yet.</p>
                            <a href="booking.php" class="btn-primary-red mt-2"><i class="fas fa-plus"></i> Book Now</a>
                        </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-dark-custom w-100" id="bookingsTable">
                            <thead>
                                <tr><th>Ref</th><th>Route</th><th>Date</th><th>Seat</th><th>Fare</th><th>Status</th><th>Ticket</th><th>Cancel</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $b):
                                    $cls = match($b['status']) {
                                        'confirmed' => 'badge-active',
                                        'pending'   => 'badge-pending',
                                        'cancelled' => 'badge-danger',
                                        default     => 'badge-inactive'
                                    };
                                    $canCancel = !in_array($b['status'], ['cancelled','completed'])
                                                 && (int)$b['seconds_until_departure'] > 7200;
                                    $tooLate   = !in_array($b['status'], ['cancelled','completed'])
                                                 && (int)$b['seconds_until_departure'] <= 7200;
                                ?>
                                <tr id="booking-row-<?= (int)$b['id'] ?>">
                                    <td><code style="color:var(--primary)"><?= htmlspecialchars($b['booking_ref']) ?></code></td>
                                    <td style="font-size:.85rem"><?= htmlspecialchars($b['from_name']) ?> &rarr; <?= htmlspecialchars($b['to_name']) ?></td>
                                    <td style="font-size:.85rem"><?= date('d M Y', strtotime($b['journey_date'])) ?><br><small style="color:var(--text-muted)"><?= date('h:i A', strtotime($b['departure_time'])) ?></small></td>
                                    <td><span class="route-badge"><?= htmlspecialchars($b['seat_number']) ?></span></td>
                                    <td style="color:var(--primary);font-weight:600">&#8360;<?= number_format($b['fare']) ?></td>
                                    <td id="status-cell-<?= (int)$b['id'] ?>">
                                        <span class="<?= $cls ?>"><?= ucfirst($b['status']) ?></span>
                                    </td>
                                    <!-- Ticket actions -->
                                    <td>
                                        <div style="display:flex;flex-wrap:wrap;gap:4px">
                                            <a href="ticket.php?id=<?= (int)$b['id'] ?>" class="bk-action-btn bk-btn-view" title="View Ticket">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                            <button class="bk-action-btn bk-btn-img"
                                                    onclick="quickSaveImage(<?= (int)$b['id'] ?>)"
                                                    title="Save as Image">
                                                <i class="fas fa-image"></i>
                                            </button>
                                            <button class="bk-action-btn bk-btn-pdf"
                                                    onclick="quickDownloadPDF(<?= (int)$b['id'] ?>)"
                                                    title="Download PDF">
                                                <i class="fas fa-file-pdf"></i>
                                            </button>
                                            <button class="bk-action-btn bk-btn-print"
                                                    onclick="quickPrint(<?= (int)$b['id'] ?>)"
                                                    title="Print Ticket">
                                                <i class="fas fa-print"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <!-- Cancel -->
                                    <td>
                                        <?php if ($canCancel): ?>
                                            <button class="btn-cancel-ticket"
                                                    data-id="<?= (int)$b['id'] ?>"
                                                    data-ref="<?= htmlspecialchars($b['booking_ref']) ?>"
                                                    data-departure="<?= htmlspecialchars($b['departure_datetime']) ?>"
                                                    data-seconds="<?= (int)$b['seconds_until_departure'] ?>"
                                                    onclick="confirmCancel(this)">
                                                <i class="fas fa-times-circle"></i> Cancel
                                            </button>
                                        <?php elseif ($tooLate): ?>
                                            <button class="btn-cancel-closed" disabled
                                                    title="Ticket cancellation is not allowed within 2 hours of departure.">
                                                <i class="fas fa-lock"></i> Closed
                                            </button>
                                        <?php else: ?>
                                            <span style="color:var(--text-muted);font-size:.78rem">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
<?php
/* Ticket helper scripts (QR, html2canvas, jsPDF, action functions) */
$dummyTicket = ['booking_ref' => '', 'route_name' => '', 'from_name' => '', 'to_name' => '',
                'passenger_name' => '', 'seat_number' => '', 'journey_date' => date('Y-m-d'),
                'departure_time' => '00:00:00', 'bus_number' => '', 'ac' => 0,
                'payment_method' => '', 'fare' => 0, 'booked_at' => date('Y-m-d H:i:s'), 'status' => ''];
echo ticketScripts($dummyTicket);
?>
<style>
/* ── Cancel button ── */
.btn-cancel-ticket {
    display: inline-flex; align-items: center; gap: 5px;
    background: transparent;
    border: 1.5px solid #EF4444;
    color: #EF4444;
    border-radius: 8px;
    padding: 5px 11px;
    font-size: .78rem;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    transition: background .2s, color .2s, box-shadow .2s;
    white-space: nowrap;
}
.btn-cancel-ticket:hover {
    background: #EF4444;
    color: #fff;
    box-shadow: 0 3px 12px rgba(239,68,68,.35);
}
.btn-cancel-ticket:disabled {
    opacity: .5;
    cursor: not-allowed;
    pointer-events: none;
}

/* ── Cancellation Closed button ── */
.btn-cancel-closed {
    display: inline-flex; align-items: center; gap: 5px;
    background: transparent;
    border: 1.5px solid #6B7280;
    color: #6B7280;
    border-radius: 8px;
    padding: 5px 11px;
    font-size: .78rem;
    font-weight: 600;
    cursor: not-allowed;
    font-family: inherit;
    white-space: nowrap;
    opacity: .75;
}

/* ── Confirm modal overlay ── */
#cancelModal {
    display: none;
    position: fixed; inset: 0;
    background: rgba(0,0,0,.55);
    backdrop-filter: blur(4px);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    animation: cmFadeIn .2s ease;
}
#cancelModal.open { display: flex; }
@keyframes cmFadeIn { from{opacity:0} to{opacity:1} }
.cm-box {
    background: var(--bg, #fff);
    border: 1px solid var(--glass-border, #E5E7EB);
    border-radius: 18px;
    padding: 28px 28px 22px;
    width: 100%;
    max-width: 420px;
    box-shadow: 0 20px 60px rgba(0,0,0,.25);
    animation: cmSlide .22s cubic-bezier(.4,0,.2,1);
    position: relative;
}
@keyframes cmSlide { from{transform:translateY(18px);opacity:0} to{transform:translateY(0);opacity:1} }
.cm-icon {
    width: 52px; height: 52px; border-radius: 50%;
    background: rgba(239,68,68,.1);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.4rem; color: #EF4444;
    margin: 0 auto 14px;
}
.cm-title {
    font-weight: 800; font-size: 1.05rem;
    text-align: center; margin-bottom: 6px;
    color: var(--text, #111827);
}
.cm-sub {
    font-size: .85rem; color: var(--text-muted, #6B7280);
    text-align: center; line-height: 1.5; margin-bottom: 18px;
}
.cm-policy {
    background: rgba(239,68,68,.06);
    border: 1px solid rgba(239,68,68,.15);
    border-radius: 10px;
    padding: 10px 14px;
    font-size: .8rem;
    color: var(--text-muted, #6B7280);
    margin-bottom: 20px;
    display: flex; gap: 8px; align-items: flex-start;
}
.cm-policy i { color: #EF4444; margin-top: 2px; flex-shrink: 0; }
.cm-actions { display: flex; gap: 10px; }
.cm-btn-cancel {
    flex: 1;
    background: linear-gradient(135deg, #EF4444, #FF6B57);
    color: #fff; border: none; border-radius: 10px;
    padding: 10px; font-size: .88rem; font-weight: 700;
    cursor: pointer; font-family: inherit;
    transition: box-shadow .2s, transform .15s;
    box-shadow: 0 4px 16px rgba(239,68,68,.3);
}
.cm-btn-cancel:hover { transform: translateY(-1px); box-shadow: 0 6px 22px rgba(239,68,68,.45); }
.cm-btn-cancel:disabled { opacity: .6; cursor: not-allowed; transform: none; }
.cm-btn-keep {
    flex: 1;
    background: transparent;
    border: 1.5px solid var(--glass-border, #E5E7EB);
    color: var(--text-muted, #6B7280);
    border-radius: 10px;
    padding: 10px; font-size: .88rem; font-weight: 600;
    cursor: pointer; font-family: inherit;
    transition: border-color .2s, color .2s;
}
.cm-btn-keep:hover { border-color: #9CA3AF; color: var(--text, #111827); }

/* ── Toast notification ── */
#cancelToast {
    position: fixed;
    bottom: 28px; right: 28px;
    z-index: 10000;
    min-width: 300px; max-width: 380px;
    background: #161B22;
    border: 1px solid #2B313A;
    border-radius: 14px;
    padding: 14px 18px;
    display: flex; align-items: flex-start; gap: 12px;
    box-shadow: 0 8px 32px rgba(0,0,0,.4);
    transform: translateY(80px); opacity: 0;
    transition: transform .35s cubic-bezier(.4,0,.2,1), opacity .35s;
    pointer-events: none;
}
#cancelToast.show { transform: translateY(0); opacity: 1; pointer-events: auto; }
.toast-icon {
    width: 34px; height: 34px; border-radius: 50%; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    font-size: .95rem;
}
.toast-icon.success { background: rgba(74,222,128,.15); color: #4ADE80; }
.toast-icon.error   { background: rgba(239,68,68,.15);  color: #EF4444; }
.toast-body { flex: 1; min-width: 0; }
.toast-title { font-weight: 700; font-size: .88rem; color: #F5F5F5; margin-bottom: 2px; }
.toast-msg   { font-size: .78rem; color: #9CA3AF; line-height: 1.4; }

/* dark-theme modal */
body.dark-theme .cm-box {
    background: #161B22;
    border-color: #2B313A;
}
body.dark-theme .cm-title { color: #F5F5F5; }
body.dark-theme .cm-sub   { color: #9CA3AF; }
body.dark-theme .cm-policy { background: rgba(255,77,79,.06); border-color: rgba(255,77,79,.15); color: #9CA3AF; }
body.dark-theme .cm-btn-keep { border-color: #2B313A; color: #9CA3AF; }
body.dark-theme .cm-btn-keep:hover { border-color: #4B5563; color: #F5F5F5; }
</style>

<!-- Cancel Confirm Modal -->
<div id="cancelModal" role="dialog" aria-modal="true" aria-labelledby="cmTitle">
    <div class="cm-box">
        <div class="cm-icon"><i class="fas fa-ticket-alt"></i></div>
        <div class="cm-title" id="cmTitle">Cancel Ticket?</div>
        <div class="cm-sub" id="cmSub">Are you sure you want to cancel booking <strong id="cmRef"></strong>?</div>
        <div class="cm-policy">
            <i class="fas fa-info-circle"></i>
            <span>Cancellation is allowed only if departure is more than 2 hours away. This action cannot be undone.</span>
        </div>
        <div class="cm-actions">
            <button class="cm-btn-cancel" id="cmConfirmBtn" onclick="executeCancel()"><i class="fas fa-times-circle"></i> Yes, Cancel Ticket</button>
            <button class="cm-btn-keep" onclick="closeModal()">Keep Ticket</button>
        </div>
    </div>
</div>

<!-- Toast -->
<div id="cancelToast">
    <div class="toast-icon" id="toastIcon"><i id="toastIconI" class="fas fa-check"></i></div>
    <div class="toast-body">
        <div class="toast-title" id="toastTitle">Success</div>
        <div class="toast-msg"  id="toastMsg"></div>
    </div>
</div>

<script>
/* ── Tab switcher ── */
function showTab(name) {
    ['profile','password','bookings'].forEach(t => {
        document.getElementById('tab-content-' + t).style.display = t === name ? 'block' : 'none';
        const btn = document.getElementById('tab-' + t);
        btn.style.background  = t === name ? 'var(--primary)' : 'var(--dark-3)';
        btn.style.color       = t === name ? '#fff' : 'var(--text-muted)';
        btn.style.borderColor = t === name ? 'var(--primary)' : 'var(--glass-border)';
    });
}
showTab('profile');

/* ── Cancellation ── */
const CANCEL_URL = '<?= APP_URL ?>/api/cancel_booking.php';
const CSRF_TOKEN = '<?= $_SESSION['csrf_token'] ?? '' ?>';

let _pendingId  = null;
let _pendingBtn = null;

/**
 * Client-side 2-hour guard (server always re-validates).
 * data-seconds is set at PHP render time from MySQL TIMESTAMPDIFF.
 */
function confirmCancel(btn) {
    const secondsLeft = parseInt(btn.dataset.seconds, 10);

    /* Re-check with elapsed time since page load */
    const pageLoadAge = Math.floor((Date.now() - window._pageLoadTime) / 1000);
    const adjusted    = secondsLeft - pageLoadAge;

    if (adjusted <= 7200) {
        /* Disable button immediately and show toast */
        btn.disabled = true;
        btn.className = 'btn-cancel-closed';
        btn.innerHTML = '<i class="fas fa-lock"></i> Cancellation Closed';
        btn.title = 'Ticket cancellation is not allowed within 2 hours of departure.';
        showToast('error', 'Cancellation Closed',
            'Ticket cancellation is not allowed within 2 hours of departure.');
        return;
    }

    _pendingId  = parseInt(btn.dataset.id, 10);
    _pendingBtn = btn;
    document.getElementById('cmRef').textContent = btn.dataset.ref;
    document.getElementById('cancelModal').classList.add('open');
    document.getElementById('cmConfirmBtn').disabled = false;
}

function closeModal() {
    document.getElementById('cancelModal').classList.remove('open');
    _pendingId  = null;
    _pendingBtn = null;
}

/* Close modal on backdrop click */
document.getElementById('cancelModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});

function executeCancel() {
    if (!_pendingId) return;

    const confirmBtn = document.getElementById('cmConfirmBtn');
    confirmBtn.disabled = true;
    confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Cancelling…';

    const body = new URLSearchParams({
        booking_id: _pendingId,
        csrf_token: CSRF_TOKEN
    });

    fetch(CANCEL_URL, { method: 'POST', body })
        .then(r => r.json())
        .then(data => {
            closeModal();
            if (data.success) {
                /* Update status cell */
                const cell = document.getElementById('status-cell-' + _pendingId);
                if (cell) cell.innerHTML = '<span class="badge-danger">Cancelled</span>';

                /* Replace cancel button with dash */
                if (_pendingBtn) {
                    _pendingBtn.outerHTML = '<span style="color:var(--text-muted);font-size:.78rem">&mdash;</span>';
                }

                showToast('success', 'Ticket Cancelled', data.message);
            } else {
                showToast('error', 'Cannot Cancel', data.message);
                /* If server says too late, update button */
                if (_pendingBtn && data.message.includes('2 hours')) {
                    _pendingBtn.disabled = true;
                    _pendingBtn.className = 'btn-cancel-closed';
                    _pendingBtn.innerHTML = '<i class="fas fa-lock"></i> Cancellation Closed';
                }
            }
        })
        .catch(() => {
            closeModal();
            showToast('error', 'Network Error', 'Could not reach the server. Please try again.');
        });
}

let _toastTimer = null;
function showToast(type, title, msg) {
    const toast = document.getElementById('cancelToast');
    const icon  = document.getElementById('toastIcon');
    const iconI = document.getElementById('toastIconI');
    document.getElementById('toastTitle').textContent = title;
    document.getElementById('toastMsg').textContent   = msg;
    icon.className  = 'toast-icon ' + type;
    iconI.className = type === 'success' ? 'fas fa-check' : 'fas fa-exclamation-circle';
    toast.classList.add('show');
    clearTimeout(_toastTimer);
    _toastTimer = setTimeout(() => toast.classList.remove('show'), 4500);
}

/* Record page load time for client-side elapsed adjustment */
window._pageLoadTime = Date.now();
</script>
