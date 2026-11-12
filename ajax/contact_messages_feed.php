<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

try {
    if ($action === 'mark_read') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("UPDATE contact_messages SET status = 'read' WHERE id = ? AND status = 'unread'")->execute([$id]);
        }
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'thread') {
        $ticketNo = trim((string)($_GET['ticket'] ?? ''));
        if ($ticketNo === '') {
            throw new Exception('ticket required');
        }
        $threadStmt = $pdo->prepare("SELECT id, ticket_no, sender_type, sender_name, message, visible_to_user, created_at FROM support_conversations WHERE ticket_no = ? ORDER BY created_at ASC");
        $threadStmt->execute([$ticketNo]);
        $thread = $threadStmt->fetchAll(PDO::FETCH_ASSOC);

        $attachStmt = $pdo->prepare("SELECT id, original_name, file_path, mime_type, file_size, visible_to_user, created_at FROM support_attachments WHERE ticket_no = ? AND visible_to_user >= 1 ORDER BY created_at ASC");
        $attachStmt->execute([$ticketNo]);
        $attachments = array_map(function ($row) {
            $row['download_url'] = APP_URL . '/uploads/' . ltrim($row['file_path'], '/');
            return $row;
        }, $attachStmt->fetchAll(PDO::FETCH_ASSOC));

        $activityStmt = $pdo->prepare("SELECT action, details, actor_type, actor_name, created_at FROM support_activity WHERE ticket_no = ? ORDER BY created_at ASC");
        $activityStmt->execute([$ticketNo]);
        $activity = $activityStmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'thread' => $thread, 'attachments' => $attachments, 'activity' => $activity]);
        exit;
    }

    $messages = $pdo->query("SELECT id, ticket_no, name, email, subject, message, status, created_at, reply FROM contact_messages ORDER BY created_at DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode([
        'success' => true,
        'count' => count($messages),
        'unread' => count(array_filter($messages, fn($m) => ($m['status'] ?? 'unread') === 'unread')),
        'messages' => $messages,
    ]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
