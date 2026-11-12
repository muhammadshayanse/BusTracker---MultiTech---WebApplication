<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// Handle cancel
if (isset($_GET['cancel']) && is_numeric($_GET['cancel'])) {
    try {
        $pdo->prepare("UPDATE tickets SET status='cancelled' WHERE id=?")->execute([(int)$_GET['cancel']]);
        $pdo->prepare("UPDATE bookings SET status='cancelled' WHERE id=(SELECT booking_id FROM tickets WHERE id=?)")->execute([(int)$_GET['cancel']]);
        flashMessage('success','Ticket cancelled.');
    } catch(Exception $e) { flashMessage('danger','Error: '.$e->getMessage()); }
    redirect(APP_URL.'/admin/tickets.php');
}

// Stats
function dbQ($pdo,$sql){ try{return(int)$pdo->query($sql)->fetchColumn();}catch(Exception $e){return 0;} }
$totalTickets    = dbQ($pdo,"SELECT COUNT(*) FROM tickets");
$activeTickets   = dbQ($pdo,"SELECT COUNT(*) FROM tickets WHERE status='active'");
$usedTickets     = dbQ($pdo,"SELECT COUNT(*) FROM tickets WHERE status='used'");
$cancelledTickets= dbQ($pdo,"SELECT COUNT(*) FROM tickets WHERE status='cancelled'");
$todayTickets    = dbQ($pdo,"SELECT COUNT(*) FROM tickets WHERE DATE(issued_at)=CURDATE()");

// Filters
$status = sanitize($_GET['status'] ?? '');
$search = sanitize($_GET['search'] ?? '');
$page   = max(1,(int)($_GET['page']??1));
$limit  = 15; $offset = ($page-1)*$limit;

$where = "WHERE 1=1";
$params = [];
if ($status) { $where .= " AND t.status=?"; $params[] = $status; }
if ($search) { $where .= " AND (t.ticket_ref LIKE ? OR u.name LIKE ? OR b.booking_ref LIKE ?)"; $params = array_merge($params,["%$search%","%$search%","%$search%"]); }

try {
    $total = $pdo->prepare("SELECT COUNT(*) FROM tickets t JOIN bookings b ON t.booking_id=b.id JOIN users u ON t.user_id=u.id $where");
    $total->execute($params); $total = $total->fetchColumn();
    $pages = max(1,ceil($total/$limit));

    $tickets = $pdo->prepare("
        SELECT t.*, b.booking_ref, b.passenger_name, b.fare, b.journey_date, b.seat_number,
               u.name AS user_name, u.email AS user_email,
               s1.name AS from_name, s2.name AS to_name, bus.bus_number
        FROM tickets t
        JOIN bookings b ON t.booking_id=b.id
        JOIN users u ON t.user_id=u.id
        JOIN routes r ON b.route_id=r.id
        JOIN stations s1 ON r.from_station_id=s1.id
        JOIN stations s2 ON r.to_station_id=s2.id
        LEFT JOIN buses bus ON b.bus_id=bus.id
        $where ORDER BY t.issued_at DESC LIMIT $limit OFFSET $offset
    ");
    $tickets->execute($params);
    $tickets = $tickets->fetchAll();
} catch(Exception $e) { $tickets=[]; $total=0; $pages=1; }

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Tickets — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn p-0 d-lg-none" style="color:var(--text)" onclick="toggleSidebar()"><i class="fas fa-bars fa-lg"></i></button>
            <h5 style="margin:0;font-weight:700">Ticket Management</h5>
        </div>
    </div>
    <div class="admin-page-content">
        <?php if($flash): ?>
        <div class="alert-custom alert-<?= $flash['type'] ?> mb-3"><i class="fas fa-info-circle"></i> <?= htmlspecialchars($flash['message']) ?></div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <?php foreach([
                ['Total Tickets',$totalTickets,'fa-ticket-alt','blue'],
                ['Active',$activeTickets,'fa-check-circle','green'],
                ['Used',$usedTickets,'fa-check-double','teal'],
                ['Cancelled',$cancelledTickets,'fa-times-circle','red'],
                ["Today's Tickets",$todayTickets,'fa-calendar-day','purple'],
            ] as [$lbl,$val,$ic,$col]):
            $colors=['blue'=>['rgba(37,99,235,.1)','#2563eb'],'green'=>['rgba(22,163,74,.1)','#16a34a'],'teal'=>['rgba(13,148,136,.1)','#0d9488'],'red'=>['rgba(239,68,68,.1)','#EF4444'],'purple'=>['rgba(124,58,237,.1)','#7c3aed']];
            [$bg,$fg]=$colors[$col];
            ?>
            <div class="col-6 col-md-4 col-xl">
                <div class="glass-card d-flex align-items-center gap-3 p-3">
                    <div style="width:44px;height:44px;border-radius:10px;background:<?=$bg?>;display:flex;align-items:center;justify-content:center;color:<?=$fg?>;font-size:1.1rem;flex-shrink:0"><i class="fas <?=$ic?>"></i></div>
                    <div><div style="font-size:1.4rem;font-weight:900;color:var(--text)"><?= number_format($val) ?></div><div style="font-size:.75rem;color:var(--text-muted)"><?=$lbl?></div></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Filters -->
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2 flex-wrap align-items-end">
                <div style="flex:1;min-width:180px">
                    <label style="font-size:.75rem;color:var(--text-muted);font-weight:600;display:block;margin-bottom:4px">SEARCH</label>
                    <input type="text" name="search" class="form-control-dark form-control" placeholder="Ticket ref, passenger, booking..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div style="min-width:140px">
                    <label style="font-size:.75rem;color:var(--text-muted);font-weight:600;display:block;margin-bottom:4px">STATUS</label>
                    <select name="status" class="form-control-dark form-select">
                        <option value="">All Status</option>
                        <option value="active"    <?= $status==='active'    ?'selected':'' ?>>Active</option>
                        <option value="used"      <?= $status==='used'      ?'selected':'' ?>>Used</option>
                        <option value="cancelled" <?= $status==='cancelled' ?'selected':'' ?>>Cancelled</option>
                        <option value="expired"   <?= $status==='expired'   ?'selected':'' ?>>Expired</option>
                    </select>
                </div>
                <button type="submit" class="btn-primary-red"><i class="fas fa-search"></i> Filter</button>
                <a href="tickets.php" class="btn-outline-red">Clear</a>
            </form>
        </div>

        <!-- Table -->
        <div class="glass-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span style="font-size:.85rem;color:var(--text-muted)"><?= $total ?> tickets found</span>
            </div>
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead><tr><th>Ticket Ref</th><th>Passenger</th><th>Route</th><th>Journey Date</th><th>Seat</th><th>Fare</th><th>Status</th><th>Issued</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach($tickets as $t):
                        $sc = match($t['status']){'active'=>'badge-active','used'=>'badge-inactive','cancelled'=>'badge-danger',default=>'badge-pending'};
                    ?>
                    <tr>
                        <td><strong style="color:var(--primary)"><?= htmlspecialchars($t['ticket_ref']) ?></strong><br><small style="color:var(--text-muted)"><?= htmlspecialchars($t['booking_ref']) ?></small></td>
                        <td><?= htmlspecialchars($t['passenger_name']) ?><br><small style="color:var(--text-muted)"><?= htmlspecialchars($t['user_email']) ?></small></td>
                        <td style="font-size:.83rem"><?= htmlspecialchars($t['from_name']) ?> → <?= htmlspecialchars($t['to_name']) ?></td>
                        <td style="font-size:.83rem"><?= date('d M Y',strtotime($t['journey_date'])) ?></td>
                        <td><span class="route-badge"><?= htmlspecialchars($t['seat_number']) ?></span></td>
                        <td style="color:var(--primary);font-weight:600">₨<?= number_format($t['fare']) ?></td>
                        <td><span class="<?= $sc ?>"><?= ucfirst($t['status']) ?></span></td>
                        <td style="font-size:.8rem;color:var(--text-muted)"><?= date('d M H:i',strtotime($t['issued_at'])) ?></td>
                        <td>
                            <button class="btn-outline-red" style="padding:5px 9px;font-size:.78rem" onclick="showQR('<?= htmlspecialchars($t['ticket_ref']) ?>','<?= htmlspecialchars($t['passenger_name']) ?>','<?= htmlspecialchars($t['from_name'].' → '.$t['to_name']) ?>')">
                                <i class="fas fa-qrcode"></i>
                            </button>
                            <?php if($t['status']==='active'): ?>
                            <a href="?cancel=<?= $t['id'] ?>" class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;margin-left:4px" onclick="return confirm('Cancel this ticket?')">
                                <i class="fas fa-times"></i>
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($tickets)): ?>
                    <tr><td colspan="9" style="text-align:center;padding:2rem;color:var(--text-muted)"><i class="fas fa-ticket-alt" style="font-size:2rem;opacity:.3;display:block;margin-bottom:.5rem"></i>No tickets found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <!-- Pagination -->
            <?php if($pages>1): ?>
            <div class="d-flex justify-content-center gap-2 mt-4 flex-wrap">
                <?php for($i=1;$i<=$pages;$i++): ?>
                <a href="?page=<?=$i?>&status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>"
                   style="width:34px;height:34px;border-radius:8px;display:flex;align-items:center;justify-content:center;background:<?=$i===$page?'var(--primary)':'var(--bg)'?>;color:<?=$i===$page?'#fff':'var(--text-muted)'?>;border:1.5px solid <?=$i===$page?'var(--primary)':'var(--glass-border)'?>;text-decoration:none;font-size:.82rem;font-weight:600">
                    <?=$i?>
                </a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- QR Modal -->
<div class="modal fade modal-dark" id="qrModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content text-center">
            <div class="modal-header" style="background:linear-gradient(135deg,#EF4444,#FF6B3D);border-radius:12px 12px 0 0">
                <h6 class="modal-title" style="color:#fff;font-weight:800"><i class="fas fa-qrcode me-2"></i>QR Ticket</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" style="filter:invert(1)"></button>
            </div>
            <div class="modal-body p-4">
                <div id="qrCanvas" style="display:flex;justify-content:center;margin-bottom:1rem"></div>
                <div id="qrTicketRef" style="font-weight:800;font-size:1rem;color:var(--primary)"></div>
                <div id="qrPassenger" style="font-size:.85rem;color:var(--text);margin-top:4px"></div>
                <div id="qrRoute" style="font-size:.8rem;color:var(--text-muted);margin-top:2px"></div>
                <button class="btn-primary-red mt-3" style="width:100%;justify-content:center" onclick="window.print()">
                    <i class="fas fa-print"></i> Print Ticket
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
function showQR(ref, passenger, route) {
    document.getElementById('qrCanvas').innerHTML = '';
    document.getElementById('qrTicketRef').textContent = ref;
    document.getElementById('qrPassenger').textContent = passenger;
    document.getElementById('qrRoute').textContent = route;
    new QRCode(document.getElementById('qrCanvas'), {
        text: ref + '|' + passenger + '|' + route,
        width: 180, height: 180,
        colorDark: '#EF4444', colorLight: '#ffffff'
    });
    new bootstrap.Modal(document.getElementById('qrModal')).show();
}
</script>
</body>
</html>
