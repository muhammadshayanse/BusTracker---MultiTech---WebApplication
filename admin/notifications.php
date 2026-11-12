<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD']==='POST' && verifyCSRF($_POST['csrf_token']??'')) {
    $action = $_POST['action']??'';
    if ($action==='send') {
        $title   = sanitize($_POST['title']);
        $message = sanitize($_POST['message']);
        $type    = sanitize($_POST['type']);
        $channel = sanitize($_POST['channel']);
        $target  = trim((string)($_POST['target'] ?? 'all'));

        $validTypes = ['info','success','warning','danger'];
        $validChannels = ['web','sms','email','push'];

        if ($title === '' || $message === '') {
            flashMessage('danger','Title and message are required.');
        } elseif (!in_array($type, $validTypes, true)) {
            flashMessage('danger','Invalid notification type selected.');
        } elseif (!in_array($channel, $validChannels, true)) {
            flashMessage('danger','Invalid notification channel selected.');
        } else {
            $adminId = $_SESSION['admin_id'] ?? null;
            if ($target === 'all') {
                $users = $pdo->prepare("SELECT id FROM users WHERE status='active'");
                $users->execute();
                $activeUsers = $users->fetchAll(PDO::FETCH_ASSOC);
                if (empty($activeUsers)) {
                    flashMessage('danger','No active users found to send notification.');
                } else {
                    $sentCount = 0;
                    foreach ($activeUsers as $u) {
                        if (createNotification($pdo, (int)$u['id'], $title, $message, $type, 'announcement', $channel, 'admin', $adminId) > 0) {
                            $sentCount++;
                        }
                    }
                    flashMessage('success','Notification sent to ' . $sentCount . ' user(s).');
                }
            } else {
                $uid = (int)$target;
                $userStmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND status = 'active' LIMIT 1");
                $userStmt->execute([$uid]);
                if (!$userStmt->fetch()) {
                    flashMessage('danger','Selected user not found.');
                } else {
                    if (createNotification($pdo, $uid, $title, $message, $type, 'announcement', $channel, 'admin', $adminId) > 0) {
                        flashMessage('success','Notification sent.');
                    } else {
                        flashMessage('warning','Notification was not created. It may already exist.');
                    }
                }
            }
        }
    } elseif ($action==='mark_read') {
        $pdo->query("UPDATE notifications SET is_read=1 WHERE user_id IS NULL");
        flashMessage('success','All marked as read.');
    } elseif ($action==='delete') {
        $pdo->prepare("DELETE FROM notifications WHERE id=?")->execute([(int)$_POST['notif_id']]);
        flashMessage('success','Deleted.');
    }
    redirect(APP_URL.'/admin/notifications.php');
}

function dbQ($p,$s){try{return(int)$p->query($s)->fetchColumn();}catch(Exception $e){return 0;}}
$totalNotifs  = dbQ($pdo,"SELECT COUNT(*) FROM notifications");
$unreadNotifs = dbQ($pdo,"SELECT COUNT(*) FROM notifications WHERE is_read=0");
$todayNotifs  = dbQ($pdo,"SELECT COUNT(*) FROM notifications WHERE DATE(created_at)=CURDATE()");

try {
    $notifs = $pdo->query("
        SELECT n.*, u.name AS user_name
        FROM notifications n
        LEFT JOIN users u ON n.user_id=u.id
        ORDER BY n.created_at DESC LIMIT 50
    ")->fetchAll();
    $users = $pdo->query("SELECT id,name,email FROM users WHERE status='active' ORDER BY name LIMIT 200")->fetchAll();
} catch(Exception $e){ $notifs=[]; $users=[]; }

$flash = getFlash();
$csrfToken = generateCSRF();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Notifications — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn p-0 d-lg-none" style="color:var(--text)" onclick="toggleSidebar()"><i class="fas fa-bars fa-lg"></i></button>
            <h5 style="margin:0;font-weight:700">Notifications</h5>
        </div>
        <form method="POST" style="display:inline">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="mark_read">
            <button type="submit" class="btn-outline-red" style="padding:7px 14px;font-size:.83rem"><i class="fas fa-check-double"></i> Mark All Read</button>
        </form>
    </div>
    <div class="admin-page-content">
        <?php if($flash): ?>
        <div class="alert-custom alert-<?= $flash['type'] ?> mb-3"><i class="fas fa-bell"></i> <?= htmlspecialchars($flash['message']) ?></div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Send Form -->
            <div class="col-lg-4">
                <div class="glass-card">
                    <h6 style="font-weight:800;margin-bottom:1.2rem"><i class="fas fa-paper-plane me-2" style="color:#EF4444"></i>Send Notification</h6>
                    <form method="POST">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="send">
                        <div class="mb-3">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">TITLE *</label>
                            <input type="text" name="title" class="form-control-dark form-control" required placeholder="Notification title">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">MESSAGE *</label>
                            <textarea name="message" class="form-control-dark form-control" rows="3" required placeholder="Your message..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">TYPE</label>
                            <select name="type" class="form-control-dark form-select">
                                <option value="info">Info</option>
                                <option value="success">Success</option>
                                <option value="warning">Warning</option>
                                <option value="danger">Alert</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">CHANNEL</label>
                            <select name="channel" class="form-control-dark form-select">
                                <option value="web">Web</option>
                                <option value="sms">SMS</option>
                                <option value="email">Email</option>
                                <option value="push">Push</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">SEND TO</label>
                            <select name="target" class="form-control-dark form-select">
                                <option value="all">All Users</option>
                                <?php foreach($users as $u): ?>
                                <option value="<?=$u['id']?>"><?= htmlspecialchars($u['name']) ?> (<?= htmlspecialchars($u['email']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn-primary-red w-100" style="justify-content:center">
                            <i class="fas fa-paper-plane"></i> Send Notification
                        </button>
                    </form>
                </div>

                <!-- Stats -->
                <div class="row g-3 mt-1">
                    <?php foreach([['Total',$totalNotifs,'fa-bell','blue'],['Unread',$unreadNotifs,'fa-bell-slash','red'],["Today's",$todayNotifs,'fa-calendar-day','green']] as [$l,$v,$i,$c]):
                    $colors=['blue'=>['rgba(37,99,235,.1)','#2563eb'],'red'=>['rgba(239,68,68,.1)','#EF4444'],'green'=>['rgba(22,163,74,.1)','#16a34a']];
                    [$bg,$fg]=$colors[$c]; ?>
                    <div class="col-4">
                        <div class="glass-card text-center p-3">
                            <div style="width:36px;height:36px;border-radius:9px;background:<?=$bg?>;display:flex;align-items:center;justify-content:center;color:<?=$fg?>;margin:0 auto .5rem"><i class="fas <?=$i?>" style="font-size:.85rem"></i></div>
                            <div style="font-size:1.2rem;font-weight:900;color:var(--text)"><?=$v?></div>
                            <div style="font-size:.7rem;color:var(--text-muted)"><?=$l?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- History -->
            <div class="col-lg-8">
                <div class="glass-card">
                    <h6 style="font-weight:800;margin-bottom:1rem"><i class="fas fa-history me-2" style="color:#EF4444"></i>Notification History</h6>
                    <div class="row gx-2 gy-3 mb-3 align-items-center">
                        <div class="col-12 col-md-4">
                            <input id="notifSearch" class="form-control-dark form-control" type="search" placeholder="Search ticket, name, email, subject...">
                        </div>
                        <div class="col-6 col-md-2" style="min-width:0;">
                            <select id="notifFilter" class="form-control-dark form-select" style="width:100%;">
                                <option value="all">All</option>
                                <option value="unread">Unread</option>
                                <option value="read">Read</option>
                                <option value="replied">Replied</option>
                                <option value="bookings">Bookings</option>
                                <option value="payments">Payments</option>
                                <option value="support">Support</option>
                                <option value="system">System</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2" style="min-width:0;">
                            <select id="notifSort" class="form-control-dark form-select" style="max-width:150px;width:100%;">
                                <option value="newest">Newest First</option>
                                <option value="oldest">Oldest First</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-4 d-flex gap-2 justify-content-md-end">
                            <button id="exportCsvBtn" type="button" class="btn-outline-red" style="padding:7px 12px;font-size:.82rem">Export CSV</button>
                            <button id="exportExcelBtn" type="button" class="btn-outline-red" style="padding:7px 12px;font-size:.82rem">Export Excel</button>
                            <button id="exportPdfBtn" type="button" class="btn-outline-red" style="padding:7px 12px;font-size:.82rem">Export PDF</button>
                        </div>
                    </div>
                    <div class="row gx-3 gy-2 mb-3">
                        <div class="col-4"><div class="glass-card p-3 text-center" style="background:rgba(31,41,55,.7)"><div style="font-size:.75rem;color:var(--text-muted)">Total Notifications</div><div id="notifTotalCount" style="font-size:1.15rem;font-weight:900;color:var(--text);">0</div></div></div>
                        <div class="col-4"><div class="glass-card p-3 text-center" style="background:rgba(31,41,55,.7)"><div style="font-size:.75rem;color:var(--text-muted)">Unread</div><div id="notifUnreadCount" style="font-size:1.15rem;font-weight:900;color:var(--text);">0</div></div></div>
                        <div class="col-4"><div class="glass-card p-3 text-center" style="background:rgba(31,41,55,.7)"><div style="font-size:.75rem;color:var(--text-muted)">Today</div><div id="notifTodayCount" style="font-size:1.15rem;font-weight:900;color:var(--text);">0</div></div></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table-dark-custom w-100" id="notificationsTable">
                            <thead><tr><th>Title</th><th>Message</th><th>Type</th><th>Channel</th><th>Recipient</th><th>Sent</th><th>Actions</th></tr></thead>
                            <tbody>
                            <?php foreach($notifs as $n):
                                $tc=match($n['type']){'success'=>'badge-active','warning'=>'badge-pending','danger'=>'badge-danger',default=>'badge-inactive'};
                            ?>
                            <tr style="<?= !$n['is_read']?'font-weight:600':'' ?>">
                                <td style="font-size:.85rem"><?= htmlspecialchars($n['title']) ?></td>
                                <td style="font-size:.8rem;color:var(--text-muted);max-width:180px"><?= htmlspecialchars(substr($n['message'],0,60)) ?>...</td>
                                <td><span class="<?=$tc?>"><?= ucfirst($n['type']) ?></span></td>
                                <td style="font-size:.8rem"><i class="fas fa-<?= $n['channel']==='sms'?'sms':($n['channel']==='email'?'envelope':($n['channel']==='push'?'mobile-alt':'globe')) ?> me-1"></i><?= ucfirst($n['channel']??'web') ?></td>
                                <td style="font-size:.8rem"><?= $n['user_id'] ? htmlspecialchars($n['user_name']??'User #'.$n['user_id']) : '<span style="color:#EF4444">All Users</span>' ?></td>
                                <td style="font-size:.78rem;color:var(--text-muted)"><?= date('d M H:i',strtotime($n['created_at'])) ?></td>
                                <td>
                                    <button type="button" class="btn-outline-red" style="padding:4px 10px;font-size:.75rem;margin-right:4px;white-space:nowrap" onclick="viewNotification(<?= (int)$n['id'] ?>)"><i class="fas fa-eye me-1"></i>View</button>
                                    <button type="button" class="btn-outline-red" style="padding:4px 10px;font-size:.75rem;margin-right:4px;white-space:nowrap" onclick="replyNotification(<?= (int)$n['id'] ?>)"><i class="fas fa-reply me-1"></i>Reply</button>
                                    <form method="POST" style="display:inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="notif_id" value="<?= (int)$n['id'] ?>">
                                        <button type="submit" class="btn-outline-red" style="padding:4px 10px;font-size:.75rem;white-space:nowrap" onclick="return confirm('Delete?')"><i class="fas fa-trash me-1"></i>Delete</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($notifs)): ?><tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--text-muted)">No notifications yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap">
                        <div id="notifSummary" style="font-size:.88rem;color:var(--text-muted);">1/1 pages</div>
                        <div id="notifPager" class="d-flex flex-wrap gap-1"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
(function(){
    var currentPage = 1;
    var currentData = [];
    var lastTotal = 0;
    var notificationsRefreshPaused = false;
    var renderButton = function(label, onClick){
        return '<button type="button" class="btn-outline-red" style="padding:4px 8px;font-size:.76rem;margin-right:4px;white-space:nowrap;" onclick="' + onClick + '">' + label + '</button>';
    };

    function escapeHtml(value){
        return (value || '').toString().replace(/[&<>"']/g, function(c){
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[c];
        });
    }

    function updateSummary(total, unread, today, page, pages){
        document.getElementById('notifTotalCount').textContent = total;
        document.getElementById('notifUnreadCount').textContent = unread;
        document.getElementById('notifTodayCount').textContent = today;
        document.getElementById('notifSummary').textContent = page + '/' + pages + ' pages';
    }

    function renderRows(items){
        var tbody = document.querySelector('#notificationsTable tbody');
        if (!tbody) return;
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--text-muted)"><i class="fas fa-bell"></i> No notifications found.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(function(item){
            var badge = item.status === 'replied' ? 'badge-active' : (item.status === 'read' ? 'badge-pending' : 'badge-danger');
            var recipient = item.user_id ? escapeHtml(item.user_name || 'User #' + item.user_id) + '<br><span style="font-size:.75rem;color:var(--text-muted);">' + escapeHtml(item.user_email || '') + '</span>' : '<span style="color:#EF4444">All Users</span>';
            var actions = '';
            actions += '<button type="button" class="btn-outline-red" style="padding:4px 10px;font-size:.75rem;margin-right:3px;white-space:nowrap" onclick="viewNotification(' + item.id + ')"><i class="fas fa-eye me-1"></i>View</button>';
            actions += '<button type="button" class="btn-outline-red" style="padding:4px 10px;font-size:.75rem;margin-right:3px;white-space:nowrap" onclick="replyNotification(' + item.id + ')"><i class="fas fa-reply me-1"></i>Reply</button>';
            actions += '<button type="button" class="btn-outline-red" style="padding:4px 10px;font-size:.75rem;white-space:nowrap" onclick="deleteNotification(' + item.id + ')"><i class="fas fa-trash me-1"></i>Delete</button>';

            return '<tr style="' + (!item.is_read ? 'font-weight:600;' : '') + '">' +
                '<td style="font-size:.85rem">' + escapeHtml(item.title) + '</td>' +
                '<td style="font-size:.8rem;color:var(--text-muted);max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + escapeHtml(item.message) + '</td>' +
                '<td><span class="' + badge + '">' + escapeHtml(item.notif_type.replace('_',' ').replace(/\b\w/g,function(c){return c.toUpperCase();})) + '</span></td>' +
                '<td style="font-size:.8rem">' + escapeHtml(item.type) + '</td>' +
                '<td style="font-size:.8rem">' + recipient + '</td>' +
                '<td style="font-size:.78rem;color:var(--text-muted)">' + escapeHtml(item.time) + '</td>' +
                '<td>' + actions + '</td>' +
                '</tr>';
        }).join('');
    }

    function renderPager(page, pages){
        var pager = document.getElementById('notifPager');
        if (!pager) return;
        var html = '';
        for (var i = 1; i <= pages; i++) {
            var active = i === page;
            html += '<button type="button" class="btn-outline-red" style="padding:5px 10px;font-size:.78rem;' + (active ? 'background:var(--primary);color:#fff;border-color:var(--primary);' : '') + '" onclick="fetchNotifications(' + i + ')">' + i + '</button>';
        }
        pager.innerHTML = html;
    }

    function playSound(){
        try {
            var audio = new Audio('data:audio/wav;base64,UklGRhQAAABXQVZFZm10IBAAAAABAAEAESsAACJWAAACABAAZGF0YRAAAAAA');
            audio.play().catch(function(){});
        } catch (e) {}
    }

    window.fetchNotifications = function(page){
        page = page || 1;
        currentPage = page;
        var q = document.getElementById('notifSearch').value.trim();
        var f = document.getElementById('notifFilter').value;
        var s = document.getElementById('notifSort').value;
        var url = '<?= APP_URL ?>/ajax/notifications.php?action=admin_feed&page=' + page + '&per_page=20&filter=' + encodeURIComponent(f) + '&sort=' + encodeURIComponent(s) + '&search=' + encodeURIComponent(q);
        fetch(url, { credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(data){
                if (!data || !data.success) return;
                renderRows(data.notifications || []);
                renderPager(data.page || 1, data.pages || 1);
                updateSummary(data.total || 0, data.unread || 0, data.today || 0, data.page || 1, data.pages || 1);
                if (lastTotal && data.total > lastTotal) {
                    playSound();
                }
                lastTotal = data.total;
                currentData = data.notifications || [];
            });
    };

    window.viewNotification = function(id){
        if (!id) return;
        notificationsRefreshPaused = true;
        fetch('<?= APP_URL ?>/ajax/notifications.php?action=detail&id=' + encodeURIComponent(id), { credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(data){
                if (!data || !data.success) { notificationsRefreshPaused = false; return; }
                var n = data.notification;
                document.getElementById('viewTicketNo').textContent = n.ticket_no || 'N/A';
                document.getElementById('viewUserName').textContent = n.user_name || 'Guest';
                document.getElementById('viewUserEmail').textContent = n.user_email || 'N/A';
                document.getElementById('viewSubject').textContent = n.support_subject || n.title;
                document.getElementById('viewMessage').textContent = n.support_message || n.message;
                document.getElementById('viewWhen').textContent = n.created_at;
                document.getElementById('viewStatus').textContent = n.status || 'unread';
                document.getElementById('viewReply').textContent = n.reply || n.support_reply || 'No reply yet.';
                document.getElementById('viewProfile').style.display = n.user_name ? 'block' : 'none';
                document.getElementById('viewProfileName').textContent = n.user_name || '';
                document.getElementById('viewProfileEmail').textContent = n.user_email || '';
                var avatar = document.getElementById('viewProfileAvatar');
                if (avatar) {
                    if (n.avatar) {
                        avatar.src = n.avatar;
                        avatar.style.display = 'inline-flex';
                    } else {
                        avatar.style.display = 'none';
                    }
                }
                var viewModal = new bootstrap.Modal(document.getElementById('viewNotificationModal'));
                viewModal.show();
                document.getElementById('viewNotificationModal').addEventListener('hidden.bs.modal', function onHide(){
                    notificationsRefreshPaused = false;
                    document.getElementById('viewNotificationModal').removeEventListener('hidden.bs.modal', onHide);
                });
                fetch('<?= APP_URL ?>/ajax/notifications.php?action=admin_mark_read', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'csrf_token=' + encodeURIComponent('<?= $csrfToken ?>') + '&id=' + encodeURIComponent(id)
                }).then(function(){ if (!notificationsRefreshPaused) fetchNotifications(currentPage); });
            }).catch(function(){ notificationsRefreshPaused = false; });
    };

    window.replyNotification = function(id){
        if (!id) return;
        notificationsRefreshPaused = true;
        document.getElementById('replyNotifId').value = id;
        document.getElementById('replyMessage').value = '';
        var replyModal = new bootstrap.Modal(document.getElementById('replyNotificationModal'));
        replyModal.show();
        document.getElementById('replyNotificationModal').addEventListener('hidden.bs.modal', function onHide(){
            notificationsRefreshPaused = false;
            document.getElementById('replyNotificationModal').removeEventListener('hidden.bs.modal', onHide);
        });
    };

    window.sendReplyNotification = function(){
        var id = parseInt(document.getElementById('replyNotifId').value, 10);
        var reply = document.getElementById('replyMessage').value.trim();
        if (!id || !reply) {
            alert('Please enter a reply message.');
            return;
        }
        fetch('<?= APP_URL ?>/ajax/notifications.php?action=admin_reply', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'csrf_token=' + encodeURIComponent('<?= $csrfToken ?>') + '&id=' + encodeURIComponent(id) + '&reply=' + encodeURIComponent(reply)
        }).then(function(r){ return r.json(); }).then(function(data){
            if (data && data.success) {
                new bootstrap.Modal(document.getElementById('replyNotificationModal')).hide();
                fetchNotifications(currentPage);
            } else {
                alert(data.error || 'Unable to send reply.');
            }
        });
    };

    window.deleteNotification = function(id){
        if (!id) return;
        if (!confirm('Are you sure you want to delete this notification?')) return;
        fetch('<?= APP_URL ?>/ajax/notifications.php?action=admin_delete', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'csrf_token=' + encodeURIComponent('<?= $csrfToken ?>') + '&id=' + encodeURIComponent(id)
        }).then(function(r){ return r.json(); }).then(function(data){
            if (data && data.success) {
                fetchNotifications(currentPage);
            } else {
                alert(data.error || 'Unable to delete notification.');
            }
        });
    };

    function buildExportRows(items) {
        return items.map(function(item){
            return {
                'Ticket Number': item.ticket_no || '',
                'User Name': item.user_name || '',
                'User Email': item.user_email || '',
                'Title': item.title || '',
                'Message': item.message || '',
                'Reply': item.reply || '',
                'Status': item.status || '',
                'Type': item.notif_type || '',
                'Created At': item.created_at || '',
                'Read At': item.read_at || '',
                'Replied At': item.replied_at || ''
            };
        });
    }

    function downloadFile(filename, content, mime) {
        var link = document.createElement('a');
        link.href = 'data:' + mime + ';charset=utf-8,' + encodeURIComponent(content);
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    window.exportCsv = function(){
        var rows = buildExportRows(currentData);
        if (!rows.length) return alert('No notifications to export.');
        var header = Object.keys(rows[0]).join(',');
        var csv = header + '\n' + rows.map(function(row){
            return Object.values(row).map(function(value){
                var escaped = (value || '').toString().replace(/"/g,'""');
                return '"' + escaped + '"';
            }).join(',');
        }).join('\n');
        downloadFile('notifications.csv', csv, 'text/csv');
    };

    window.exportExcel = function(){
        var rows = buildExportRows(currentData);
        if (!rows.length) return alert('No notifications to export.');
        var header = Object.keys(rows[0]).join('\t');
        var tsv = header + '\n' + rows.map(function(row){
            return Object.values(row).map(function(value){
                return (value || '').toString().replace(/\t/g, ' ');
            }).join('\t');
        }).join('\n');
        downloadFile('notifications.xls', tsv, 'application/vnd.ms-excel');
    };

    window.exportPdf = function(){
        if (!currentData.length) return alert('No notifications to export.');
        if (!window.jspdf) return alert('PDF export is not available.');
        var doc = new window.jspdf.jsPDF();
        var y = 18;
        doc.setFontSize(14);
        doc.text('Notifications', 14, y);
        y += 10;
        doc.setFontSize(10);
        currentData.forEach(function(item, idx){
            if (y > 270) { doc.addPage(); y = 18; }
            doc.text('Ticket: ' + (item.ticket_no || 'N/A'), 14, y);
            y += 6;
            doc.text('User: ' + (item.user_name || 'All Users'), 14, y);
            y += 6;
            doc.text('Title: ' + (item.title || ''), 14, y);
            y += 6;
            doc.text('Status: ' + (item.status || 'unread') + ' | Type: ' + (item.notif_type || ''), 14, y);
            y += 8;
            if (idx < currentData.length - 1) {
                doc.line(14, y, 196, y);
                y += 6;
            }
        });
        doc.save('notifications.pdf');
    };

    document.getElementById('notifSearch').addEventListener('input', function(){ fetchNotifications(1); });
    document.getElementById('notifFilter').addEventListener('change', function(){ fetchNotifications(1); });
    document.getElementById('notifSort').addEventListener('change', function(){ fetchNotifications(1); });
    document.getElementById('exportCsvBtn').addEventListener('click', exportCsv);
    document.getElementById('exportExcelBtn').addEventListener('click', exportExcel);
    document.getElementById('exportPdfBtn').addEventListener('click', exportPdf);
    document.getElementById('replySendBtn').addEventListener('click', sendReplyNotification);

    fetchNotifications(1);
    setInterval(function(){ if (!notificationsRefreshPaused) fetchNotifications(currentPage); }, 5000);
})();
</script>

<!-- View Modal -->
<div class="modal fade modal-dark" id="viewNotificationModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Notification Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">Ticket Number</div><div id="viewTicketNo" style="font-weight:700;color:var(--text)"></div></div>
                    <div class="col-md-6"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">Status</div><div id="viewStatus" style="font-weight:700;color:var(--primary)"></div></div>
                    <div class="col-md-6"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">User Name</div><div id="viewUserName" style="font-weight:700;color:var(--text)"></div></div>
                    <div class="col-md-6"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">User Email</div><div id="viewUserEmail" style="font-weight:700;color:var(--text)"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">Subject</div><div id="viewSubject" style="font-weight:700;color:var(--text)"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">Message</div><div id="viewMessage" style="background:var(--bg-alt);border-radius:8px;padding:12px;font-size:.88rem;color:var(--text);white-space:pre-wrap"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">Reply</div><div id="viewReply" style="background:var(--bg-alt);border-radius:8px;padding:12px;font-size:.88rem;color:var(--text);white-space:pre-wrap"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">Date & Time</div><div id="viewWhen" style="font-weight:700;color:var(--text)"></div></div>
                    <div class="col-12" id="viewProfile" style="display:none;border-top:1px solid rgba(255,255,255,.08);padding-top:1rem">
                        <div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:.5rem">User Profile</div>
                        <div class="d-flex align-items-center gap-3">
                            <img id="viewProfileAvatar" src="" alt="Avatar" style="width:56px;height:56px;border-radius:16px;object-fit:cover;display:none">
                            <div>
                                <div id="viewProfileName" style="font-weight:700;color:var(--text)"></div>
                                <div id="viewProfileEmail" style="font-size:.85rem;color:var(--text-muted)"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Reply Modal -->
<div class="modal fade modal-dark" id="replyNotificationModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Reply to Notification</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" id="replyNotifId" value="">
                <div class="mb-3">
                    <label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">Reply Message</label>
                    <textarea id="replyMessage" class="form-control-dark form-control" rows="5" placeholder="Write your reply..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Close</button>
                <button type="button" id="replySendBtn" class="btn-primary-red"><i class="fas fa-paper-plane"></i> Send Reply</button>
            </div>
        </div>
    </div>
</div>
</body>
</html>
