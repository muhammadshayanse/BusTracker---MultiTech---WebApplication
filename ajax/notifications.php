<?php
require_once '../includes/config.php';
require_once '../includes/session.php';

header('Content-Type: application/json');

if (!isLoggedIn() && !isAdminLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'unauthenticated']);
    exit;
}

$uid     = isLoggedIn() ? (int)$_SESSION['user_id'] : 0;
$isAdmin = isAdminLoggedIn();
$action  = $_GET['action'] ?? $_POST['action'] ?? 'fetch';

function formatRelativeTime(string $createdAt): string {
    $now = time();
    $ts  = strtotime($createdAt);
    $diff = $now - $ts;
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return (int)($diff / 60) . ' min ago';
    if ($diff < 86400) return (int)($diff / 3600) . ' hr ago';
    if ($diff < 172800) return 'Yesterday ' . date('g:i A', $ts);
    return date('d M, g:i A', $ts);
}

function normalizeRow(array $r): array {
    $typeMap = [
        'booking_confirmed'  => ['icon' => 'bi-ticket-perforated-fill', 'color' => '#16a34a'],
        'booking_cancelled'  => ['icon' => 'bi-x-circle-fill',          'color' => '#EF4444'],
        'bus_delayed'        => ['icon' => 'bi-clock-fill',              'color' => '#F59E0B'],
        'bus_arriving'       => ['icon' => 'bi-geo-alt-fill',            'color' => '#3B82F6'],
        'bus_arrived'        => ['icon' => 'bi-check-circle-fill',       'color' => '#16a34a'],
        'route_updated'      => ['icon' => 'bi-signpost-2-fill',         'color' => '#8B5CF6'],
        'admin_reply'        => ['icon' => 'bi-reply-fill',              'color' => '#2563eb'],
        'contact_message'    => ['icon' => 'bi-envelope-fill',           'color' => '#EF4444'],
        'announcement'       => ['icon' => 'bi-megaphone-fill',          'color' => '#EF4444'],
        'payment_success'    => ['icon' => 'bi-check-circle-fill',       'color' => '#16a34a'],
        'payment_failed'     => ['icon' => 'bi-x-circle-fill',          'color' => '#EF4444'],
        'payment_alert'      => ['icon' => 'bi-exclamation-circle-fill', 'color' => '#F59E0B'],
    ];

    $notifType = $r['notif_type'] ?? 'announcement';
    $meta = $typeMap[$notifType] ?? $typeMap['announcement'];

    return [
        'id'         => (int)$r['id'],
        'user_id'    => $r['user_id'] !== null ? (int)$r['user_id'] : null,
        'user_name'  => $r['user_name'] ?? null,
        'user_email' => $r['user_email'] ?? null,
        'ticket_no'  => $r['ticket_no'] ?? null,
        'title'      => $r['title'],
        'message'    => $r['message'],
        'reply'      => $r['reply'] ?? null,
        'type'       => $r['type'],
        'notif_type' => $notifType,
        'status'     => $r['status'] ?? 'unread',
        'is_read'    => (bool)$r['is_read'],
        'created_at' => $r['created_at'],
        'read_at'    => $r['read_at'] ?? null,
        'replied_at' => $r['replied_at'] ?? null,
        'link'       => $r['link'] ?? null,
        'icon'       => $meta['icon'],
        'color'      => $meta['color'],
        'time'       => formatRelativeTime($r['created_at']),
        'support_subject' => $r['support_subject'] ?? null,
        'support_message' => $r['support_message'] ?? null,
        'support_reply'   => $r['support_reply'] ?? null,
        'avatar' => $r['avatar'] ?? null,
    ];
}

try {
    if ($action === 'fetch') {
        $stmt = $pdo->prepare(
            "SELECT id, user_id, recipient_type, title, message, type, notif_type, status, is_read, created_at, link
             FROM notifications
             WHERE user_id = ? OR (user_id IS NULL AND recipient_type IN ('all','user'))
             ORDER BY created_at DESC
             LIMIT 30"
        );
        $stmt->execute([$uid]);
        $rows = $stmt->fetchAll();

        $items = array_map('normalizeRow', $rows);
        $unread = count(array_filter($rows, fn($r) => !$r['is_read']));
        $supportUnread = count(array_filter($items, fn($row) => !$row['is_read'] && (in_array($row['notif_type'], ['contact_message','admin_reply'], true))));

        echo json_encode(['success' => true, 'unread' => $unread, 'support_unread' => $supportUnread, 'notifications' => $items]);
        exit;
    }

    if ($action === 'detail') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            throw new Exception('invalid notification id');
        }
        $stmt = $pdo->prepare(
            "SELECT n.*, u.name AS user_name, u.email AS user_email, u.avatar AS avatar,
                    c.subject AS support_subject, c.message AS support_message, c.reply AS support_reply
             FROM notifications n
             LEFT JOIN users u ON n.user_id = u.id
             LEFT JOIN contact_messages c ON n.ticket_no = c.ticket_no
             WHERE n.id = ?"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new Exception('notification not found');
        }
        if (!$isAdmin && !(
            $row['user_id'] === $uid ||
            ($row['user_id'] === null && in_array($row['recipient_type'], ['all','user'], true))
        )) {
            throw new Exception('unauthorized');
        }

        echo json_encode(['success' => true, 'notification' => normalizeRow($row)]);
        exit;
    }

    if ($action === 'mark_read') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE notifications SET status = 'read', is_read = 1, read_at = NOW() WHERE id = ? AND (user_id = ? OR (user_id IS NULL AND recipient_type IN ('all','user'))) ");
            $stmt->execute([$id, $uid]);
        }
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'mark_all_read') {
        $pdo->prepare("UPDATE notifications SET status = 'read', is_read = 1, read_at = NOW() WHERE user_id = ? OR (user_id IS NULL AND recipient_type IN ('all','user'))")
            ->execute([$uid]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'admin_feed' && $isAdmin) {
        $search = trim((string)($_GET['search'] ?? ''));
        $filter = trim((string)($_GET['filter'] ?? 'all'));
        $sort   = strtolower(trim((string)($_GET['sort'] ?? 'newest')));
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $sqlWhere = 'WHERE 1=1';
        $params   = [];

        if ($search !== '') {
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $sqlWhere .= " AND (n.ticket_no LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR c.subject LIKE ? OR n.title LIKE ? OR n.message LIKE ?)";
            $params = array_fill(0, 6, $term);
        }

        if ($filter === 'unread') {
            $sqlWhere .= " AND n.status = 'unread'";
        } elseif ($filter === 'read') {
            $sqlWhere .= " AND n.status = 'read'";
        } elseif ($filter === 'replied') {
            $sqlWhere .= " AND n.status = 'replied'";
        } elseif ($filter === 'bookings') {
            $sqlWhere .= " AND n.notif_type IN ('booking_confirmed','booking_cancelled','bus_delayed','bus_arriving','bus_arrived','route_updated')";
        } elseif ($filter === 'payments') {
            $sqlWhere .= " AND n.notif_type IN ('payment_success','payment_failed','payment_alert')";
        } elseif ($filter === 'support') {
            $sqlWhere .= " AND n.notif_type IN ('contact_message','admin_reply')";
        } elseif ($filter === 'system') {
            $sqlWhere .= " AND (n.user_id IS NULL OR n.notif_type = 'announcement')";
        }

        if ($sort === 'oldest') {
            $order = 'ASC';
        } elseif ($sort === 'newest') {
            $order = 'DESC';
        } else {
            $order = 'DESC';
        }

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications n
             LEFT JOIN users u ON n.user_id = u.id
             LEFT JOIN contact_messages c ON n.ticket_no = c.ticket_no
             $sqlWhere");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $unreadStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications n
             LEFT JOIN users u ON n.user_id = u.id
             LEFT JOIN contact_messages c ON n.ticket_no = c.ticket_no
             $sqlWhere AND n.status = 'unread'");
        $unreadStmt->execute($params);
        $unread = (int)$unreadStmt->fetchColumn();

        $todayStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications n
             LEFT JOIN users u ON n.user_id = u.id
             LEFT JOIN contact_messages c ON n.ticket_no = c.ticket_no
             $sqlWhere AND DATE(n.created_at) = CURDATE()");
        $todayStmt->execute($params);
        $today = (int)$todayStmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT n.*, u.name AS user_name, u.email AS user_email, c.subject AS support_subject
             FROM notifications n
             LEFT JOIN users u ON n.user_id = u.id
             LEFT JOIN contact_messages c ON n.ticket_no = c.ticket_no
             $sqlWhere
             ORDER BY n.created_at $order
             LIMIT ? OFFSET ?");
        foreach ($params as $idx => $val) {
            $stmt->bindValue($idx + 1, $val, PDO::PARAM_STR);
        }
        $stmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        $items = array_map('normalizeRow', $rows);

        echo json_encode([
            'success' => true,
            'notifications' => $items,
            'total' => $total,
            'unread' => $unread,
            'today' => $today,
            'page' => $page,
            'pages' => max(1, (int)ceil($total / $perPage)),
        ]);
        exit;
    }

    if ($action === 'admin_mark_read' && $isAdmin) {
        if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
            throw new Exception('invalid csrf token');
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("UPDATE notifications SET status = CASE WHEN status = 'unread' THEN 'read' ELSE status END, is_read = 1, read_at = NOW() WHERE id = ?")
                ->execute([$id]);
        }
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'admin_reply' && $isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
            throw new Exception('invalid csrf token');
        }
        $id = (int)($_POST['id'] ?? 0);
        $replyText = trim((string)($_POST['reply'] ?? ''));
        if ($id <= 0 || $replyText === '') {
            throw new Exception('invalid request');
        }
        $stmt = $pdo->prepare("SELECT user_id, ticket_no, title, message FROM notifications WHERE id = ?");
        $stmt->execute([$id]);
        $notif = $stmt->fetch();
        if (!$notif) {
            throw new Exception('notification not found');
        }
        $notifUserId = !empty($notif['user_id']) ? (int)$notif['user_id'] : null;
        if ($notifUserId === null && !empty($notif['ticket_no'])) {
            $ownerStmt = $pdo->prepare("SELECT user_id FROM contact_messages WHERE ticket_no = ? LIMIT 1");
            $ownerStmt->execute([$notif['ticket_no']]);
            $ownerRow = $ownerStmt->fetch(PDO::FETCH_ASSOC);
            if ($ownerRow && !empty($ownerRow['user_id'])) {
                $notifUserId = (int)$ownerRow['user_id'];
            }
        }

        $pdo->prepare("UPDATE notifications SET reply = ?, status = 'replied', replied_at = NOW(), is_read = 1, read_at = NOW() WHERE id = ?")
            ->execute([$replyText, $id]);

        if (!empty($notif['ticket_no'])) {
            $pdo->prepare("UPDATE contact_messages SET reply = ?, status = 'replied', replied_at = NOW() WHERE ticket_no = ?")
                ->execute([$replyText, $notif['ticket_no']]);

            saveSupportConversation(
                $pdo,
                $notif['ticket_no'],
                'admin',
                $_SESSION['admin_id'] ?? null,
                $_SESSION['admin_name'] ?? 'Admin',
                $replyText,
                true
            );
            recordSupportActivity(
                $pdo,
                $notif['ticket_no'],
                'admin_reply',
                'Admin replied to support notification.',
                'admin',
                $_SESSION['admin_id'] ?? null,
                $_SESSION['admin_name'] ?? 'Admin'
            );
        }

        if (!empty($notifUserId)) {
            $replyLink = '/contact.php?ticket=' . urlencode($notif['ticket_no']);
            createNotification(
                $pdo,
                $notifUserId,
                'Support Reply',
                'Admin has replied to your support request.',
                'success',
                'admin_reply',
                'web',
                'admin',
                $_SESSION['admin_id'] ?? null,
                $replyLink,
                $notif['ticket_no']
            );
        }

        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'admin_delete' && $isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
            throw new Exception('invalid csrf token');
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM notifications WHERE id = ?")->execute([$id]);
        }
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'unknown action']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
