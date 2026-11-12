<?php
/**
 * includes/schedule.php
 * Dynamic bus scheduling — 07:00 AM to 10:00 PM, every 30 minutes.
 * Uses Asia/Karachi timezone. No extra DB table required.
 */

define('SCHEDULE_START',    '07:00:00');
define('SCHEDULE_END',      '22:00:00');
define('SCHEDULE_INTERVAL', 30);          // minutes

function getFixedDepartureTimes(): array {
    return ['07:00:00','08:00:00','09:00:00','10:00:00','11:00:00','12:00:00','13:00:00','14:00:00','15:00:00','16:00:00','17:00:00','18:00:00','19:00:00','20:00:00','21:00:00','22:00:00'];
}

function normalizeDepartureTime($value): ?string {
    if (!is_string($value) && !is_numeric($value)) {
        return null;
    }

    $raw = trim((string)$value);
    if ($raw === '') return null;

    $parts = explode(':', $raw);
    if (count($parts) < 2) return null;

    $hh = (int)($parts[0] ?? 0);
    $mm = (int)($parts[1] ?? 0);
    $ss = isset($parts[2]) ? (int)$parts[2] : 0;

    if ($hh < 0 || $hh > 23 || $mm < 0 || $mm > 59 || $ss < 0 || $ss > 59) {
        return null;
    }

    return sprintf('%02d:%02d:%02d', $hh, $mm, $ss);
}

function formatDepartureTimeLabel(string $time): string {
    $stamp = strtotime($time);
    return $stamp ? date('h:i A', $stamp) : $time;
}

function ensureRouteDepartureTable(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS route_departures (
        id INT AUTO_INCREMENT PRIMARY KEY,
        route_id INT NOT NULL,
        departure_time TIME NOT NULL,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_route_departure (route_id, departure_time),
        KEY idx_route_departure (route_id, is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function ensureRouteDepartures(PDO $pdo, int $routeId): void {
    ensureRouteDepartureTable($pdo);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM route_departures WHERE route_id = ?");
    $stmt->execute([$routeId]);
    if ((int)$stmt->fetchColumn() > 0) {
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO route_departures (route_id, departure_time) VALUES (?, ?)");
    foreach (getFixedDepartureTimes() as $time) {
        $stmt->execute([$routeId, $time]);
    }
}

function parseDepartureTimeInput($input): array {
    if (is_array($input)) {
        $values = $input;
    } else {
        $values = preg_split('/[\r\n,]+/', trim((string)$input)) ?: [];
    }

    $result = [];
    foreach ($values as $value) {
        $normalized = normalizeDepartureTime($value);
        if ($normalized) {
            $result[] = $normalized;
        }
    }

    return array_values(array_unique($result));
}

function getRouteDepartureTimes(PDO $pdo, int $routeId): array {
    ensureRouteDepartureTable($pdo);
    ensureRouteDepartures($pdo, $routeId);

    $stmt = $pdo->prepare("SELECT departure_time FROM route_departures WHERE route_id = ? AND is_active = 1 ORDER BY departure_time");
    $stmt->execute([$routeId]);
    $times = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $time) {
        $normalized = normalizeDepartureTime($time);
        if ($normalized) {
            $times[] = $normalized;
        }
    }
    return $times;
}

function setRouteDepartureTimes(PDO $pdo, int $routeId, array $times): void {
    ensureRouteDepartureTable($pdo);
    $pdo->prepare("DELETE FROM route_departures WHERE route_id = ?")->execute([$routeId]);

    $normalizedTimes = parseDepartureTimeInput($times);
    if (!$normalizedTimes) {
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO route_departures (route_id, departure_time) VALUES (?, ?)");
    foreach ($normalizedTimes as $time) {
        $stmt->execute([$routeId, $time]);
    }
}

function getAvailableDepartureTimes(PDO $pdo, int $routeId, string $journeyDate, ?DateTimeInterface $now = null): array {
    if ($routeId <= 0) {
        return [];
    }

    $departureTimes = getRouteDepartureTimes($pdo, $routeId);
    if (!$departureTimes) {
        return [];
    }

    $nowObj = $now ?? karachiNow();
    $today = $nowObj->format('Y-m-d');

    if ($journeyDate < $today) {
        return [];
    }

    if ($journeyDate > $today) {
        return array_map(fn($time) => ['time' => $time, 'label' => formatDepartureTimeLabel($time)], $departureTimes);
    }

    $currentTime = $nowObj->format('H:i:s');
    if ($currentTime >= '22:00:00') {
        return [];
    }

    $available = [];
    foreach ($departureTimes as $time) {
        if ($time > $currentTime) {
            $available[] = ['time' => $time, 'label' => formatDepartureTimeLabel($time)];
        }
    }

    return $available;
}

function getBookingWindowForDate(string $journeyDate, ?DateTimeInterface $now = null, ?int $routeId = null, ?PDO $pdo = null): array {
    $nowObj = $now ?? karachiNow();
    $today  = $nowObj->format('Y-m-d');

    if ($journeyDate < $today) {
        return ['allowed' => false, 'departure' => null, 'message' => 'You cannot book tickets for past dates.'];
    }

    if ($routeId && $pdo) {
        $available = getAvailableDepartureTimes($pdo, $routeId, $journeyDate, $nowObj);
        if (!$available) {
            return ['allowed' => false, 'departure' => null, 'message' => getBookingHoursMessage(), 'suggested_departure' => '07:00:00'];
        }
        return ['allowed' => true, 'departure' => $available[0]['time'], 'message' => '', 'suggested_departure' => null];
    }

    if ($journeyDate > $today) {
        return ['allowed' => true, 'departure' => '07:00:00', 'message' => '', 'suggested_departure' => null];
    }

    $service = checkServiceHours();
    if (!$service['open']) {
        return ['allowed' => false, 'departure' => null, 'message' => getBookingHoursMessage(), 'suggested_departure' => '07:00:00'];
    }

    $nextDeparture = getNextDepartureTimeForDate($journeyDate, $nowObj);
    if ($nextDeparture === null) {
        return ['allowed' => false, 'departure' => null, 'message' => getBookingHoursMessage(), 'suggested_departure' => '07:00:00'];
    }

    return ['allowed' => true, 'departure' => $nextDeparture, 'message' => '', 'suggested_departure' => null];
}

/** Current Karachi time as DateTime. */
function karachiNow(): DateTime {
    return new DateTime('now', new DateTimeZone('Asia/Karachi'));
}

function getBookingHoursMessage(): string {
    return 'Booking is closed for today. Next bookings open at 07:00 AM tomorrow (Pakistan Time).';
}

function getNextDepartureTimeForDate(string $journeyDate, ?DateTimeInterface $now = null): ?string {
    $nowObj = $now ?? karachiNow();
    $date   = $journeyDate ?: $nowObj->format('Y-m-d');
    $timezone = new DateTimeZone('Asia/Karachi');

    if ($journeyDate < $nowObj->format('Y-m-d')) return null;
    if ($journeyDate > $nowObj->format('Y-m-d')) {
        return getFixedDepartureTimes()[0] ?? null;
    }

    $currentTime = $nowObj->format('H:i:s');
    $latest = null;
    foreach (getFixedDepartureTimes() as $slot) {
        if ($slot <= $currentTime) {
            $latest = $slot;
            continue;
        }
        return $slot;
    }

    return null;
}

/**
 * Check if bus service is open right now.
 * Returns ['open' => bool, 'message' => string]
 */
function checkServiceHours(): array {
    $now   = karachiNow();
    $date  = $now->format('Y-m-d');
    $tz    = new DateTimeZone('Asia/Karachi');
    $start = new DateTime($date . ' ' . SCHEDULE_START, $tz);
    $end   = new DateTime($date . ' ' . SCHEDULE_END,   $tz);

    $startFmt = date('h:i A', strtotime(SCHEDULE_START));
    $endFmt   = date('h:i A', strtotime(SCHEDULE_END));

    if ($now < $start) {
        return [
            'open'    => false,
            'message' => "Bus service has not started yet.<br>"
                       . "<strong>Operating Hours: {$startFmt} \u{2013} {$endFmt}</strong><br>"
                       . "First bus departs at {$startFmt}.",
        ];
    }

    if ($now >= $end) {
        return [
            'open'    => false,
            'message' => "Booking is closed for today.<br>"
                       . "<strong>Today's last bus departed at {$endFmt}.</strong><br>"
                       . "Next bookings open at 07:00 AM tomorrow (Pakistan Time).",
        ];
    }

    return ['open' => true, 'message' => ''];
}

/**
 * Next departure slot from now (Asia/Karachi).
 * Slots: 07:00, 07:30, 08:00 … 22:00.
 * Returns "HH:MM:SS" or null when service is closed.
 *
 * Examples:
 *   09:12 → 09:30
 *   09:35 → 10:00
 *   22:01 → null
 */
function getNextDepartureTime(): ?string {
    return getNextDepartureTimeForDate(karachiNow()->format('Y-m-d'));
}

/**
 * Expected arrival time = departure + route duration.
 * Returns "HH:MM:SS".
 */
function getArrivalTime(string $departureTime, int $durationMinutes): string {
    $dep = new DateTime('2000-01-01 ' . $departureTime);
    $dep->add(new DateInterval('PT' . $durationMinutes . 'M'));
    return $dep->format('H:i:s');
}

/**
 * Tracking status based on departure time + route duration.
 * Returns ['status' => string, 'label' => string, 'progress' => 0-100]
 */
function getBusTrackingStatus(string $journeyDate, string $departureTime, int $durationMinutes): array {
    $tz    = new DateTimeZone('Asia/Karachi');
    $now   = karachiNow();
    $dep   = new DateTime($journeyDate . ' ' . $departureTime, $tz);
    $arr   = clone $dep;
    $arr->add(new DateInterval('PT' . $durationMinutes . 'M'));

    $nowTs = $now->getTimestamp();
    $depTs = $dep->getTimestamp();
    $arrTs = $arr->getTimestamp();

    if ($nowTs < ($depTs - 600)) {
        return ['status' => 'waiting',     'label' => '🕐 Waiting at Terminal',      'progress' => 0];
    }
    if ($nowTs < $depTs) {
        return ['status' => 'boarding',    'label' => '🚌 Boarding — Leaving Soon',  'progress' => 5];
    }
    if ($nowTs >= $arrTs) {
        return ['status' => 'arrived',     'label' => '✅ Arrived at Destination',   'progress' => 100];
    }

    $progress = (int)(($nowTs - $depTs) / ($arrTs - $depTs) * 100);

    if ($progress < 20) {
        return ['status' => 'leaving',     'label' => '🚀 Leaving Terminal',         'progress' => $progress];
    }
    if ($progress < 75) {
        return ['status' => 'on_route',    'label' => '🛣️ On The Route',             'progress' => $progress];
    }
    return     ['status' => 'approaching', 'label' => '📍 Approaching Destination', 'progress' => $progress];
}
