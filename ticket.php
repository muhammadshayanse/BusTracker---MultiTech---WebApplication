<?php
/**
 * ticket.php — Standalone ticket viewer
 * URL: ticket.php?id=BOOKING_ID  or  ticket.php?ref=BOOKING_REF
 * Works for any previously booked ticket; never relies on session data.
 */
$pageTitle = 'View Ticket';
require_once 'includes/config.php';
require_once 'includes/session.php';
require_once 'includes/ticket_helpers.php';
requireLogin();

/* ── Fetch ticket from DB ── */
$ticket = null;
$col    = isset($_GET['id']) ? 'bk.id' : (isset($_GET['ref']) ? 'bk.booking_ref' : null);
$val    = isset($_GET['id'])  ? (int)$_GET['id']
        : (isset($_GET['ref']) ? sanitize($_GET['ref']) : null);

if ($col && $val) {
    $stmt = $pdo->prepare("
        SELECT bk.*,
               r.name        AS route_name,
               s1.name       AS from_name,
               s2.name       AS to_name,
               b.bus_number,
               b.model       AS bus_model,
               b.ac,
               d.name        AS driver_name,
               p.method      AS payment_method,
               p.payment_ref
        FROM bookings bk
        JOIN routes   r  ON bk.route_id       = r.id
        JOIN stations s1 ON r.from_station_id = s1.id
        JOIN stations s2 ON r.to_station_id   = s2.id
        LEFT JOIN buses   b ON bk.bus_id      = b.id
        LEFT JOIN drivers d ON b.driver_id    = d.id
        LEFT JOIN payments p ON p.booking_id  = bk.id
        WHERE {$col} = ? AND bk.user_id = ?
    ");
    $stmt->execute([$val, $_SESSION['user_id']]);
    $ticket = $stmt->fetch();
}

require_once 'includes/header.php';
require_once 'includes/navbar.php';

if (!$ticket): ?>
<div class="container py-5 text-center" style="position:relative;z-index:1">
    <i class="fas fa-ticket-alt" style="font-size:3rem;color:var(--text-muted)"></i>
    <h4 class="mt-3">Ticket Not Found</h4>
    <p style="color:var(--text-muted)">This ticket does not exist or does not belong to your account.</p>
    <a href="profile.php" class="btn-primary-red mt-3 d-inline-flex align-items-center gap-2">
        <i class="fas fa-arrow-left"></i> My Bookings
    </a>
</div>
<?php
    require_once 'includes/footer.php';
    exit;
endif;

$isCancelled = ($ticket['status'] === 'cancelled');
$statusCls   = match($ticket['status']) {
    'confirmed' => 'badge-active',
    'pending'   => 'badge-pending',
    'cancelled' => 'badge-danger',
    default     => 'badge-inactive'
};
?>

<div class="container py-5" style="position:relative;z-index:1">
    <div class="row justify-content-center">
        <div class="col-lg-6">

            <a href="profile.php" class="d-inline-flex align-items-center gap-2 mb-4"
               style="color:var(--text-muted);font-size:.88rem;text-decoration:none;transition:color .2s"
               onmouseover="this.style.color='var(--primary)'"
               onmouseout="this.style.color='var(--text-muted)'">
                <i class="fas fa-arrow-left"></i> Back to My Bookings
            </a>

            <?= renderTicketCard($ticket, $isCancelled, $statusCls) ?>
            <?= renderTicketActions((int)$ticket['id'], $ticket['booking_ref'], true, $ticket['status']) ?>

        </div>
    </div>
</div>

<?php
require_once 'includes/footer.php';
echo ticketScripts($ticket);
