<?php
// cleanup_expired_seat_locks.php
// Run this script from the command line or via a scheduled task to remove expired reserved seat locks.

require_once __DIR__ . '/includes/config.php';

if (PHP_SAPI !== 'cli') {
    echo "This script is intended to be run from the command line.\n";
    exit(1);
}

$deleted = cleanupExpiredSeatLocks($pdo);
echo sprintf("[%s] Expired reserved seat locks cleared: %d\n", date('Y-m-d H:i:s'), $deleted);
