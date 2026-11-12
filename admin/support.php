<?php
require_once '../includes/config.php';
require_once '../includes/mailer.php';
require_once '../includes/session.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD']==='POST' && verifyCSRF($_POST['csrf_token']??'')) {
    $action = $_POST['action']??'';
    if ($action==='update_ticket') {
        $pdo->prepare("UPDATE support_tickets SET status=?,priority=?,response=?,responded_at=NOW() WHERE id=?")
            ->execute([sanitize($_POST['status']),sanitize($_POST['priority']),sanitize($_POST['response']),(int)$_POST['id']]);
        flashMessage('success','Ticket updated.');
    } elseif ($action==='delete_ticket') {
        $pdo->prepare("DELETE FROM support_tickets WHERE id=?")->execute([(int)$_POST['id']]);
        flashMessage('success','Ticket deleted.');
    } elseif ($action==='reply_contact') {
        $id = (int)($_POST['message_id'] ?? 0);
        $reply = trim((string)($_POST['reply'] ?? ''));
        $status = trim((string)($_POST['status'] ?? 'read'));
        if ($id > 0 && $reply !== '') {
            $stmt = $pdo->prepare("SELECT user_id, email, name, ticket_no FROM contact_messages WHERE id = ?");
            $stmt->execute([$id]);
            $messageRow = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($messageRow) {
                $ticketNo = $messageRow['ticket_no'] ?: 'MSG-' . $id;
                $pdo->prepare("UPDATE contact_messages SET reply=?, status=?, replied_at=NOW(), last_updated_at=NOW() WHERE id=?")
                    ->execute([$reply, $status, $id]);

                saveSupportConversation(
                    $pdo,
                    $ticketNo,
                    'admin',
                    $_SESSION['admin_id'] ?? null,
                    $_SESSION['admin_name'] ?? 'Admin',
                    $reply,
                    true
                );
                recordSupportActivity(
                    $pdo,
                    $ticketNo,
                    'admin_reply',
                    'Admin replied to the contact message.',
                    'admin',
                    $_SESSION['admin_id'] ?? null,
                    $_SESSION['admin_name'] ?? 'Admin'
                );

                if (!empty($_FILES['reply_attachment']) && $_FILES['reply_attachment']['error'] === UPLOAD_ERR_OK) {
                    uploadSupportAttachment(
                        $pdo,
                        $_FILES['reply_attachment'],
                        $ticketNo,
                        'admin',
                        $_SESSION['admin_id'] ?? null,
                        true
                    );
                }

                if (!empty($messageRow['user_id'])) {
                    $userTitle = 'Response to your support ticket';
                    $userMessage = 'Your ticket ' . $ticketNo . ' has a new reply from our support team.';
                    $replyLink = '/contact.php?ticket=' . urlencode($ticketNo);
                    createNotification($pdo, (int)$messageRow['user_id'], $userTitle, $userMessage, 'success', 'admin_reply', 'web', 'admin', $_SESSION['admin_id'] ?? null, $replyLink, $ticketNo);
                }

                if (!empty($messageRow['email'])) {
                    $subject = 'KarachiRedBus Support Reply - ' . $ticketNo;
                    $htmlBody = '<p>Hello ' . htmlspecialchars($messageRow['name']) . ',</p>' .
                                '<p>Your support ticket <strong>' . htmlspecialchars($ticketNo) . '</strong> has received a reply from our team.</p>' .
                                '<p><strong>Your message:</strong><br>' . nl2br(htmlspecialchars($messageRow['message'])) . '</p>' .
                                '<p><strong>Admin reply:</strong><br>' . nl2br(htmlspecialchars($reply)) . '</p>' .
                                '<p>You can view the ticket status here: <a href="' . APP_URL . '/contact.php?ticket=' . urlencode($ticketNo) . '">View ticket</a></p>' .
                                '<p>Thank you,<br>KarachiRedBus Support Team</p>';
                    sendSupportEmail($messageRow['email'], $messageRow['name'] ?: 'Customer', $subject, $htmlBody);
                }

                flashMessage('success','Reply saved and user notification created.');
            } else {
                flashMessage('danger','Message not found.');
            }
        } else {
            flashMessage('danger','Reply text is required.');
        }
    } elseif ($action==='delete_contact') {
        $id = (int)($_POST['message_id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM contact_messages WHERE id=?")->execute([$id]);
            flashMessage('success','Message deleted.');
        }
    }
    redirect(APP_URL.'/admin/support.php');
}

function dbQ($p,$s){try{return(int)$p->query($s)->fetchColumn();}catch(Exception $e){return 0;}}
$openTickets     = dbQ($pdo,"SELECT COUNT(*) FROM support_tickets WHERE status='open'");
$inProgressTix   = dbQ($pdo,"SELECT COUNT(*) FROM support_tickets WHERE status='in_progress'");
$resolvedTix     = dbQ($pdo,"SELECT COUNT(*) FROM support_tickets WHERE status='resolved'");
$urgentTix       = dbQ($pdo,"SELECT COUNT(*) FROM support_tickets WHERE priority='urgent' AND status NOT IN ('resolved','closed')");

$status = sanitize($_GET['status']??'');
$ticketFilter = trim((string)($_GET['ticket'] ?? ''));
$page   = max(1,(int)($_GET['page']??1));
$limit  = 15; $offset=($page-1)*$limit;

$where="WHERE 1=1"; $params=[];
if($status){$where.=" AND status=?";$params[]=$status;}

try {
    $total=$pdo->prepare("SELECT COUNT(*) FROM support_tickets $where");$total->execute($params);$total=$total->fetchColumn();
    $pages=max(1,ceil($total/$limit));
    $tickets=$pdo->prepare("SELECT * FROM support_tickets $where ORDER BY FIELD(priority,'urgent','high','medium','low'), created_at DESC LIMIT $limit OFFSET $offset");
    $tickets->execute($params);$tickets=$tickets->fetchAll();
} catch(Exception $e){$tickets=[];$total=0;$pages=1;}

try {
    if ($ticketFilter !== '') {
        $contactStmt = $pdo->prepare("SELECT * FROM contact_messages WHERE ticket_no = ? ORDER BY created_at DESC LIMIT 100");
        $contactStmt->execute([$ticketFilter]);
        $contactMessages = $contactStmt->fetchAll();
    } else {
        $contactMessages = $pdo->query("SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 100")->fetchAll();
    }
} catch (Exception $e) {
    $contactMessages = [];
}

$flash=getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Support — <?= APP_NAME ?> Admin</title>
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
            <h5 style="margin:0;font-weight:700">Support Center</h5>
        </div>
    </div>
    <div class="admin-page-content">
        <?php if($flash): ?>
        <div class="alert-custom alert-<?= $flash['type'] ?> mb-3"><i class="fas fa-headset"></i> <?= htmlspecialchars($flash['message']) ?></div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <?php foreach([['Open',$openTickets,'fa-folder-open','red'],['In Progress',$inProgressTix,'fa-spinner','yellow'],['Resolved',$resolvedTix,'fa-check-circle','green'],['Urgent',$urgentTix,'fa-fire','red']] as [$l,$v,$i,$c]):
            $colors=['red'=>['rgba(239,68,68,.1)','#EF4444'],'yellow'=>['rgba(217,119,6,.1)','#d97706'],'green'=>['rgba(22,163,74,.1)','#16a34a']];
            [$bg,$fg]=$colors[$c]; ?>
            <div class="col-6 col-md-3">
                <div class="glass-card d-flex align-items-center gap-3 p-3">
                    <div style="width:44px;height:44px;border-radius:10px;background:<?=$bg?>;display:flex;align-items:center;justify-content:center;color:<?=$fg?>;font-size:1.1rem;flex-shrink:0"><i class="fas <?=$i?>"></i></div>
                    <div><div style="font-size:1.4rem;font-weight:900;color:var(--text)"><?=$v?></div><div style="font-size:.75rem;color:var(--text-muted)"><?=$l?></div></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Filter tabs -->
        <div class="d-flex gap-2 mb-4 flex-wrap">
            <?php foreach([['','All'],['open','Open'],['in_progress','In Progress'],['resolved','Resolved'],['closed','Closed']] as [$v,$l]): ?>
            <a href="?status=<?=$v?>" class="rt-btn <?= $status===$v?'rt-btn-primary':'rt-btn-outline' ?>" style="padding:7px 14px;font-size:.82rem;text-decoration:none"><?=$l?></a>
            <?php endforeach; ?>
        </div>

        <div class="glass-card mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 style="font-weight:800;margin:0"><i class="fas fa-envelope me-2" style="color:#EF4444"></i>Contact Messages</h6>
                <span style="font-size:.8rem;color:var(--text-muted)"><?= count($contactMessages) ?> total</span>
            </div>
            <div class="table-responsive">
                <table class="table-dark-custom w-100" id="contactMessagesTable">
                    <thead><tr><th>Ticket</th><th>Name</th><th>Subject</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($contactMessages as $msg):
                        $msgStatus = $msg['status'] ?? 'unread';
                        $msgBadge = $msgStatus === 'replied' ? 'badge-active' : ($msgStatus === 'read' ? 'badge-pending' : 'badge-danger');
                    ?>
                    <tr>
                        <td><strong style="color:var(--primary)"><?= htmlspecialchars($msg['ticket_no'] ?? 'MSG-' . $msg['id']) ?></strong></td>
                        <td>
                            <div style="font-weight:600;font-size:.88rem"><?= htmlspecialchars($msg['name']) ?></div>
                            <div style="font-size:.75rem;color:var(--text-muted)"><?= htmlspecialchars($msg['email']) ?></div>
                        </td>
                        <td style="font-size:.85rem;max-width:220px"><?= htmlspecialchars($msg['subject']) ?></td>
                        <td><span class="<?= $msgBadge ?>"><?= ucfirst($msgStatus) ?></span></td>
                        <td style="font-size:.78rem;color:var(--text-muted)"><?= date('d M Y H:i', strtotime($msg['created_at'])) ?></td>
                        <td>
                            <button class="btn-outline-red" style="padding:5px 9px;font-size:.78rem" onclick='viewContact(<?= json_encode($msg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="fas fa-eye"></i></button>
                            <button class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;margin-left:4px" onclick='replyContact(<?= json_encode($msg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="fas fa-reply"></i></button>
                            <form method="POST" style="display:inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete_contact">
                                <input type="hidden" name="message_id" value="<?= (int)$msg['id'] ?>">
                                <button type="submit" class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;margin-left:4px" onclick="return confirm('Delete this message?')"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($contactMessages)): ?><tr><td colspan="6" style="text-align:center;padding:2rem;color:var(--text-muted)"><i class="fas fa-envelope" style="font-size:2rem;opacity:.3;display:block;margin-bottom:.5rem"></i>No contact messages.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tickets -->
        <div class="glass-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span style="font-size:.85rem;color:var(--text-muted)"><?=$total?> tickets</span>
            </div>
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead><tr><th>Ticket #</th><th>Name</th><th>Subject</th><th>Category</th><th>Priority</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach($tickets as $t):
                        $sc=match($t['status']){'open'=>'badge-danger','in_progress'=>'badge-pending','resolved'=>'badge-active','closed'=>'badge-inactive',default=>'badge-inactive'};
                        $pc=match($t['priority']){'urgent'=>'#EF4444','high'=>'#d97706','medium'=>'#2563eb',default=>'#6B7280'};
                    ?>
                    <tr>
                        <td><strong style="color:var(--primary)"><?= htmlspecialchars($t['ticket_no']) ?></strong></td>
                        <td>
                            <div style="font-weight:600;font-size:.88rem"><?= htmlspecialchars($t['name']) ?></div>
                            <div style="font-size:.75rem;color:var(--text-muted)"><?= htmlspecialchars($t['email']) ?></div>
                        </td>
                        <td style="font-size:.85rem;max-width:180px"><?= htmlspecialchars($t['subject']) ?></td>
                        <td><span class="route-badge" style="font-size:.72rem"><?= ucfirst($t['category']) ?></span></td>
                        <td><span style="font-size:.8rem;font-weight:700;color:<?=$pc?>"><?= ucfirst($t['priority']) ?></span></td>
                        <td><span class="<?=$sc?>"><?= ucfirst(str_replace('_',' ',$t['status'])) ?></span></td>
                        <td style="font-size:.78rem;color:var(--text-muted)"><?= date('d M Y',strtotime($t['created_at'])) ?></td>
                        <td>
                            <button class="btn-outline-red" style="padding:5px 9px;font-size:.78rem" onclick="viewTicket(<?= htmlspecialchars(json_encode($t)) ?>)"><i class="fas fa-reply"></i></button>
                            <form method="POST" style="display:inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete_ticket">
                                <input type="hidden" name="id" value="<?=$t['id']?>">
                                <button type="submit" class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;margin-left:4px" onclick="return confirm('Delete?')"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($tickets)): ?><tr><td colspan="8" style="text-align:center;padding:2rem;color:var(--text-muted)"><i class="fas fa-headset" style="font-size:2rem;opacity:.3;display:block;margin-bottom:.5rem"></i>No support tickets.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if($pages>1): ?>
            <div class="d-flex justify-content-center gap-2 mt-4 flex-wrap">
                <?php for($i=1;$i<=$pages;$i++): ?>
                <a href="?page=<?=$i?>&status=<?= urlencode($status) ?>"
                   style="width:34px;height:34px;border-radius:8px;display:flex;align-items:center;justify-content:center;background:<?=$i===$page?'var(--primary)':'var(--bg)'?>;color:<?=$i===$page?'#fff':'var(--text-muted)'?>;border:1.5px solid <?=$i===$page?'var(--primary)':'var(--glass-border)'?>;text-decoration:none;font-size:.82rem;font-weight:600">
                    <?=$i?>
                </a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Ticket Modal -->
<div class="modal fade modal-dark" id="ticketModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Support Ticket</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">From</div><div id="tkName" style="font-weight:700;color:var(--text)"></div><div id="tkEmail" style="font-size:.8rem;color:var(--text-muted)"></div></div>
                    <div class="col-md-6"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">Subject</div><div id="tkSubject" style="font-weight:600;color:var(--text)"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:4px">Message</div><div id="tkMessage" style="background:var(--bg-alt);border-radius:8px;padding:12px;font-size:.88rem;color:var(--text)"></div></div>
                </div>
                <form method="POST" id="tkForm">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="update_ticket">
                    <input type="hidden" name="id" id="tkId">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">STATUS</label>
                            <select name="status" id="tkStatus" class="form-control-dark form-select">
                                <option value="open">Open</option><option value="in_progress">In Progress</option>
                                <option value="resolved">Resolved</option><option value="closed">Closed</option>
                            </select></div>
                        <div class="col-md-6"><label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">PRIORITY</label>
                            <select name="priority" id="tkPriority" class="form-control-dark form-select">
                                <option value="low">Low</option><option value="medium">Medium</option>
                                <option value="high">High</option><option value="urgent">Urgent</option>
                            </select></div>
                        <div class="col-12"><label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">RESPONSE</label>
                            <textarea name="response" id="tkResponse" class="form-control-dark form-control" rows="3" placeholder="Write your response..."></textarea></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Close</button>
                <button type="submit" form="tkForm" class="btn-primary-red"><i class="fas fa-paper-plane"></i> Send Response</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade modal-dark" id="contactModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Contact Message</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">From</div><div id="cmName" style="font-weight:700;color:var(--text)"></div><div id="cmEmail" style="font-size:.8rem;color:var(--text-muted)"></div></div>
                    <div class="col-md-6"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase">Subject</div><div id="cmSubject" style="font-weight:600;color:var(--text)"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:4px">Message</div><div id="cmMessage" style="background:var(--bg-alt);border-radius:8px;padding:12px;font-size:.88rem;color:var(--text)"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:4px">Ticket</div><div id="cmTicket" style="font-weight:700;color:var(--primary)"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:4px">Conversation</div><div id="cmConversation" style="background:var(--bg-alt);border-radius:8px;padding:12px;min-height:80px;font-size:.88rem;color:var(--text);white-space:pre-wrap"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:4px">Attachments</div><div id="cmAttachments" style="background:var(--bg-alt);border-radius:8px;padding:12px;font-size:.88rem;color:var(--text);"></div></div>
                    <div class="col-12"><div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;margin-bottom:4px">Activity Log</div><div id="cmActivity" style="background:var(--bg-alt);border-radius:8px;padding:12px;font-size:.88rem;color:var(--text);"></div></div>
                </div>
                <form method="POST" id="cmForm" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="reply_contact">
                    <input type="hidden" name="message_id" id="cmId">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">STATUS</label>
                            <select name="status" id="cmStatus" class="form-control-dark form-select">
                                <option value="read">Read</option>
                                <option value="replied">Replied</option>
                            </select></div>
                        <div class="col-12"><label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">REPLY</label>
                            <textarea name="reply" id="cmReply" class="form-control-dark form-control" rows="4" placeholder="Write your reply..."></textarea></div>
                        <div class="col-12"><label class="form-label" style="font-size:.8rem;font-weight:600;color:var(--text-muted)">ATTACHMENT</label>
                            <input type="file" name="reply_attachment" class="form-control-dark form-control"></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Close</button>
                <button type="submit" form="cmForm" class="btn-primary-red"><i class="fas fa-paper-plane"></i> Send Reply</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
var __rbtContactMessageMap = {};
function renderContactRows(data) {
    var table = document.getElementById('contactMessagesTable');
    if (!table) return;
    var tbody = table.querySelector('tbody');
    if (!tbody) return;
    __rbtContactMessageMap = {};
    if (!data || !data.messages || !data.messages.length) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:2rem;color:var(--text-muted)"><i class="fas fa-envelope" style="font-size:2rem;opacity:.3;display:block;margin-bottom:.5rem"></i>No contact messages.</td></tr>';
        return;
    }
    data.messages.forEach(function(msg){
        __rbtContactMessageMap[msg.id] = msg;
    });
    tbody.innerHTML = data.messages.map(function(msg){
        var status = msg.status || 'unread';
        var badge = status === 'replied' ? 'badge-active' : (status === 'read' ? 'badge-pending' : 'badge-danger');
        var ticket = msg.ticket_no || ('MSG-' + msg.id);
        var created = msg.created_at ? msg.created_at.replace(' ', 'T') : '';
        var dateLabel = created ? new Date(created).toLocaleString() : '';
        return '<tr>' +
            '<td><strong style="color:var(--primary)">' + (ticket.replace(/</g, '&lt;').replace(/>/g, '&gt;')) + '</strong></td>' +
            '<td><div style="font-weight:600;font-size:.88rem">' + (msg.name || '').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div><div style="font-size:.75rem;color:var(--text-muted)">' + (msg.email || '').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div></td>' +
            '<td style="font-size:.85rem;max-width:220px">' + (msg.subject || '').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</td>' +
            '<td><span class="' + badge + '">' + (status.charAt(0).toUpperCase() + status.slice(1)) + '</span></td>' +
            '<td style="font-size:.78rem;color:var(--text-muted)">' + dateLabel + '</td>' +
            '<td><button class="btn-outline-red" style="padding:5px 9px;font-size:.78rem" onclick="viewContactById(' + encodeURIComponent(msg.id) + ')"><i class="fas fa-eye"></i></button>' +
            '<button class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;margin-left:4px" onclick="replyContactById(' + encodeURIComponent(msg.id) + ')"><i class="fas fa-reply"></i></button>' +
            '<form method="POST" style="display:inline">' +
            '<input type="hidden" name="csrf_token" value="' + document.querySelector('input[name="csrf_token"]').value + '">' +
            '<input type="hidden" name="action" value="delete_contact">' +
            '<input type="hidden" name="message_id" value="' + (msg.id || '') + '">' +
            '<button type="submit" class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;margin-left:4px" onclick="return confirm(\'Delete this message?\')"><i class="fas fa-trash"></i></button></form></td></tr>';
    }).join('');
}

function viewContactById(messageId) {
    var message = __rbtContactMessageMap[messageId];
    if (!message) return;
    viewContact(message);
}
function replyContactById(messageId) {
    var message = __rbtContactMessageMap[messageId];
    if (!message) return;
    replyContact(message);
}
function refreshContactMessages() {
    if (window.__rbtContactFeedInFlight) return;
    window.__rbtContactFeedInFlight = true;
    fetch('<?= APP_URL ?>/ajax/contact_messages_feed.php', {credentials:'same-origin'})
        .then(function(response){ return response.json(); })
        .then(function(data){ if (data && data.success) renderContactRows(data); })
        .catch(function(){})
        .finally(function(){ window.__rbtContactFeedInFlight = false; });
}
if (!window.__rbtContactFeedTimer) {
    window.__rbtContactFeedTimer = setInterval(refreshContactMessages, 5000);
}
window.addEventListener('load', refreshContactMessages);
function viewTicket(t) {
    document.getElementById('tkName').textContent     = t.name;
    document.getElementById('tkEmail').textContent    = t.email;
    document.getElementById('tkSubject').textContent  = t.subject;
    document.getElementById('tkMessage').textContent  = t.message;
    document.getElementById('tkId').value             = t.id;
    document.getElementById('tkStatus').value         = t.status;
    document.getElementById('tkPriority').value       = t.priority;
    document.getElementById('tkResponse').value       = t.response || '';
    new bootstrap.Modal(document.getElementById('ticketModal')).show();
}
function renderSupportConversation(items) {
    var container = document.getElementById('cmConversation');
    if (!container) return;
    if (!items || !items.length) {
        container.innerHTML = '<div style="color:var(--text-muted)">No conversation history available.</div>';
        return;
    }
    container.innerHTML = items.map(function(item){
        var sender = item.sender_type === 'admin' ? 'Admin' : (item.sender_type === 'user' ? item.sender_name || 'User' : 'System');
        return '<div style="margin-bottom:1rem;padding:10px;border-radius:10px;background:' + (item.sender_type === 'admin' ? 'rgba(59,130,246,.08)' : 'rgba(16,185,129,.08)') + ';">' +
            '<div style="font-size:.8rem;color:var(--text-muted);margin-bottom:.25rem"><strong>' + sender + '</strong> • ' + item.created_at + '</div>' +
            '<div style="white-space:pre-wrap;color:var(--text);font-size:.9rem">' + item.message.replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>' +
            '</div>';
    }).join('');
}

function renderSupportAttachments(items) {
    var container = document.getElementById('cmAttachments');
    if (!container) return;
    if (!items || !items.length) {
        container.innerHTML = '<div style="color:var(--text-muted)">No attachments available.</div>';
        return;
    }
    container.innerHTML = items.map(function(item){
        var url = item.download_url || '#';
        return '<div style="margin-bottom:.75rem"><a href="' + url + '" target="_blank" style="color:var(--primary);font-size:.9rem;text-decoration:none">' +
            (item.original_name || 'Attachment') + '</a> <span style="color:var(--text-muted);font-size:.8rem">(' + (item.mime_type || '') + ', ' + (item.file_size || 0) + ' bytes)</span></div>';
    }).join('');
}

function renderSupportActivity(items) {
    var container = document.getElementById('cmActivity');
    if (!container) return;
    if (!items || !items.length) {
        container.innerHTML = '<div style="color:var(--text-muted)">No activity logged yet.</div>';
        return;
    }
    container.innerHTML = items.map(function(item){
        var actor = item.actor_type === 'admin' ? (item.actor_name || 'Admin') : (item.actor_type === 'user' ? (item.actor_name || 'User') : 'System');
        return '<div style="margin-bottom:1rem;padding:10px;border-radius:10px;background:rgba(255,255,255,.04);">' +
            '<div style="font-size:.78rem;color:var(--text-muted);margin-bottom:.3rem"><strong>' + actor + '</strong> • ' + item.action.replace(/_/g, ' ') + '</div>' +
            '<div style="font-size:.88rem;color:var(--text);white-space:pre-wrap">' + (item.details ? item.details.replace(/</g, '&lt;').replace(/>/g, '&gt;') : '') + '</div>' +
            '<div style="font-size:.75rem;color:var(--text-muted);margin-top:.4rem">' + item.created_at + '</div>' +
            '</div>';
    }).join('');
}

function replyContact(message) {
    viewContact(message);
    setTimeout(function() {
        var reply = document.getElementById('cmReply');
        var status = document.getElementById('cmStatus');
        if (reply) {
            reply.value = '';
            reply.focus();
        }
        if (status) {
            status.value = 'replied';
        }
    }, 300);
}

function viewContact(message) {
    document.getElementById('cmName').textContent = message.name || '';
    document.getElementById('cmEmail').textContent = message.email || '';
    document.getElementById('cmSubject').textContent = message.subject || '';
    document.getElementById('cmMessage').textContent = message.message || '';
    document.getElementById('cmTicket').textContent = message.ticket_no || ('MSG-' + message.id);
    document.getElementById('cmId').value = message.id || '';
    document.getElementById('cmReply').value = message.reply || '';
    document.getElementById('cmStatus').value = message.status === 'replied' ? 'replied' : 'read';
    document.getElementById('cmConversation').textContent = 'Loading conversation...';
    document.getElementById('cmAttachments').textContent = 'Loading attachments...';

    if (message.id && message.status !== 'read' && message.status !== 'replied') {
        fetch('<?= APP_URL ?>/ajax/contact_messages_feed.php?action=mark_read&id=' + encodeURIComponent(message.id), { credentials: 'same-origin' });
    }

    if (message.ticket_no) {
        fetch('<?= APP_URL ?>/ajax/contact_messages_feed.php?action=thread&ticket=' + encodeURIComponent(message.ticket_no), { credentials: 'same-origin' })
            .then(function(r){ return r.json(); })
            .then(function(data){
                if (data && data.success) {
                    renderSupportConversation(data.thread || []);
                    renderSupportAttachments(data.attachments || []);
                    renderSupportActivity(data.activity || []);
                } else {
                    document.getElementById('cmConversation').textContent = 'Unable to load conversation.';
                    document.getElementById('cmAttachments').textContent = 'Unable to load attachments.';
                    document.getElementById('cmActivity').textContent = 'Unable to load activity.';
                }
            }).catch(function(){
                document.getElementById('cmConversation').textContent = 'Unable to load conversation.';
                document.getElementById('cmAttachments').textContent = 'Unable to load attachments.';
                document.getElementById('cmActivity').textContent = 'Unable to load activity.';
            });
    } else {
        document.getElementById('cmConversation').textContent = 'No ticket number available.';
        document.getElementById('cmAttachments').textContent = 'No ticket number available.';
    }
    new bootstrap.Modal(document.getElementById('contactModal')).show();
}
</script>
</body>
</html>
