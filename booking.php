<?php
$pageTitle = 'Book Ticket';
require_once 'includes/config.php';
require_once 'includes/session.php';
require_once 'includes/ticket_helpers.php';
require_once 'includes/schedule.php';

$stations = $pdo->query("SELECT * FROM stations WHERE status='active' ORDER BY name")->fetchAll();

// Step 1: Search results
$searchResults = [];
$selectedRoute = null;
$step = 1;
$date = '';
$bookedSeats = [];
$bookingError = '';
$bookingAllowed = true;
$bookingWindowMessage = '';
$nextDeparture = null;

if (isset($_GET['from'], $_GET['to'], $_GET['date'])) {
    $from = (int)$_GET['from'];
    $to   = (int)$_GET['to'];
    $date = sanitize($_GET['date']);
    $step = 2;

    $stmt = $pdo->prepare("
        SELECT r.*, s1.name AS from_name, s2.name AS to_name,
               b.id AS bus_id, b.bus_number, b.model, b.capacity, b.ac, b.wifi,
               d.name AS driver_name
        FROM routes r
        JOIN stations s1 ON r.from_station_id = s1.id
        JOIN stations s2 ON r.to_station_id = s2.id
        LEFT JOIN buses b ON b.route_id = r.id AND b.status IN ('active','on_route')
        LEFT JOIN drivers d ON b.driver_id = d.id
        WHERE r.from_station_id = ? AND r.to_station_id = ? AND r.status = 'active'
    ");
    $stmt->execute([$from, $to, ]);
    $searchResults = $stmt->fetchAll();
}

// Step 2: Seat selection
if (isset($_GET['route'], $_GET['bus'], $_GET['date'])) {
    $routeId = (int)$_GET['route'];
    $busId   = (int)$_GET['bus'];
    $date    = sanitize($_GET['date']);
    $step    = 3;

    $selectedRoute = $pdo->prepare("
        SELECT r.*, s1.name AS from_name, s2.name AS to_name,
               b.bus_number, b.capacity, b.model, b.ac, b.wifi
        FROM routes r
        JOIN stations s1 ON r.from_station_id = s1.id
        JOIN stations s2 ON r.to_station_id = s2.id
        JOIN buses b ON b.id = ?
        WHERE r.id = ?
    ");
    $selectedRoute->execute([$busId, $routeId]);
    $selectedRoute = $selectedRoute->fetch();

    $bookingWindow = getBookingWindowForDate($date, null, (int)($selectedRoute['id'] ?? 0), $pdo);
    $bookingAllowed = $bookingWindow['allowed'];
    $bookingWindowMessage = $bookingWindow['message'];
    $nextDeparture = $bookingAllowed ? $bookingWindow['departure'] : null;
    $availableDepartures = [];
    if ($selectedRoute) {
        $availableDepartures = getAvailableDepartureTimes($pdo, (int)$selectedRoute['id'], $date, karachiNow());
    }

    // Get booked seats for this route departure, if known
    if ($selectedRoute && $nextDeparture) {
        $bookedStmt = $pdo->prepare("SELECT seat_number FROM bookings WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND status IN ('confirmed','pending')");
        $bookedStmt->execute([$busId, $date, $nextDeparture]);
    } else {
        $bookedStmt = $pdo->prepare("SELECT seat_number FROM bookings WHERE bus_id = ? AND journey_date = ? AND status IN ('confirmed','pending')");
        $bookedStmt->execute([$busId, $date]);
    }
    $bookedSeats = array_column($bookedStmt->fetchAll(), 'seat_number');

    $reservedSeats = [];
    if ($selectedRoute && $nextDeparture) {
        $reservedStmt = $pdo->prepare("
            SELECT seat_number FROM seat_locks
            WHERE bus_id = ? AND journey_date = ? AND departure_time = ?
            AND status = 'reserved' AND expires_at > NOW()"
        );
        $reservedStmt->execute([$busId, $date, $nextDeparture]);
        $reservedSeats = array_column($reservedStmt->fetchAll(), 'seat_number');
    }
}

// Operating hours / route booking window check
$serviceCheck  = checkServiceHours();
$selectedJourneyDate = isset($date) ? $date : date('Y-m-d');
if (!empty($selectedRoute) && isset($routeId) && $routeId > 0) {
    // preserve route-specific window already calculated above when selecting a specific bus
    $bookingWindow = $bookingWindow ?? getBookingWindowForDate($selectedJourneyDate, null, $routeId, $pdo);
} else {
    $bookingWindow = getBookingWindowForDate($selectedJourneyDate);
}
$bookingAllowed = $bookingWindow['allowed'];
$bookingWindowMessage = $bookingWindow['message'];
$nextDeparture = $bookingAllowed ? $bookingWindow['departure'] : null;

// Step 3: Process booking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_booking'])) {
    if (!isLoggedIn()) redirect(APP_URL . '/login.php?redirect=' . urlencode(APP_URL . '/booking.php'));

    $routeId = (int)$_POST['route_id'];
    $busId   = (int)$_POST['bus_id'];
    $date    = sanitize($_POST['journey_date']);
    $step    = 3;

    $selectedRoute = $pdo->prepare("
        SELECT r.*, s1.name AS from_name, s2.name AS to_name,
               b.bus_number, b.capacity, b.model, b.ac, b.wifi
        FROM routes r
        JOIN stations s1 ON r.from_station_id = s1.id
        JOIN stations s2 ON r.to_station_id = s2.id
        JOIN buses b ON b.id = ?
        WHERE r.id = ?
    ");
    $selectedRoute->execute([$busId, $routeId]);
    $selectedRoute = $selectedRoute->fetch();

    $requestedDepTime = normalizeDepartureTime($_POST['departure_time'] ?? '');
    $availableDepartures = getAvailableDepartureTimes($pdo, $routeId, $date, karachiNow());
    $allowedDepartureTimes = array_column($availableDepartures, 'time');
    $bookingWindow = getBookingWindowForDate($date, null, $routeId, $pdo);
    $depTime = null;
    if ($bookingWindow['allowed'] && $requestedDepTime !== null && in_array($requestedDepTime, $allowedDepartureTimes, true)) {
        $depTime = $requestedDepTime;
    } elseif ($bookingWindow['allowed'] && $allowedDepartureTimes) {
        $depTime = $allowedDepartureTimes[0];
    }

    if (!empty($depTime)) {
        $bookedStmt = $pdo->prepare("SELECT seat_number FROM bookings WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND status IN ('confirmed','pending')");
        $bookedStmt->execute([$busId, $date, $depTime]);
        $reservedStmt = $pdo->prepare("SELECT seat_number FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND departure_time = ? AND status = 'reserved' AND expires_at > NOW()");
        $reservedStmt->execute([$busId, $date, $depTime]);
    } else {
        $bookedStmt = $pdo->prepare("SELECT seat_number FROM bookings WHERE bus_id = ? AND journey_date = ? AND status IN ('confirmed','pending')");
        $bookedStmt->execute([$busId, $date]);
        $reservedStmt = $pdo->prepare("SELECT seat_number FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND status = 'reserved' AND expires_at > NOW()");
        $reservedStmt->execute([$busId, $date]);
    }
    $bookedSeats = array_column($bookedStmt->fetchAll(), 'seat_number');
    $reservedSeats = array_column($reservedStmt->fetchAll(), 'seat_number');

    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        $bookingError = 'Session expired. Please try again.';
    } else {
        $seat      = sanitize($_POST['seat_number']);
        $pName     = sanitize($_POST['passenger_name']);
        $pPhone    = sanitize($_POST['passenger_phone']);
        $pCnic     = sanitize($_POST['passenger_cnic'] ?? '');
        $fare      = (float)$_POST['fare'];
        $payMethod = sanitize($_POST['payment_method']);
        $gender    = sanitize($_POST['passenger_gender'] ?? '');

        $bookingTime = karachiNow()->format('Y-m-d H:i:s');
        $bookingTimezone = 'Asia/Karachi';
        $requestedDepTime = normalizeDepartureTime($_POST['departure_time'] ?? '');
        $availableDepartures = getAvailableDepartureTimes($pdo, $routeId, $date, karachiNow());
        $allowedDepartureTimes = array_column($availableDepartures, 'time');
        $bookingWindow = getBookingWindowForDate($date, null, $routeId, $pdo);
        $depTime = null;

        if ($bookingWindow['allowed'] && $requestedDepTime !== null && in_array($requestedDepTime, $allowedDepartureTimes, true)) {
            $depTime = $requestedDepTime;
        } elseif ($bookingWindow['allowed'] && $allowedDepartureTimes) {
            $depTime = $allowedDepartureTimes[0];
        }

        // Arrival time from route duration
        $routeRow  = $pdo->prepare("SELECT duration_minutes FROM routes WHERE id = ?");
        $routeRow->execute([$routeId]);
        $routeData = $routeRow->fetch();
        $arrTime   = $depTime ? getArrivalTime($depTime, (int)($routeData['duration_minutes'] ?? 60)) : null;

        // S01-S22 = Female reserved, S23+ = Male/General
        $seatNum    = (int)filter_var($seat, FILTER_SANITIZE_NUMBER_INT);
        $isReserved = ($seatNum >= 1 && $seatNum <= 22);

        // Validate required fields
        $bookingError = '';
        if (!$bookingWindow['allowed'])                    $bookingError = $bookingWindow['message'] ?: getBookingHoursMessage();
        elseif (!$seat)                                   $bookingError = 'Please select a seat.';
        elseif (!$gender)                                 $bookingError = 'Please select your gender.';
        elseif (!$pName)                                  $bookingError = 'Passenger name is required.';
        elseif (!preg_match('/^03[0-9]{9}$/', $pPhone))  $bookingError = 'Enter a valid phone number (03XXXXXXXXX).';
        elseif (!$payMethod)                              $bookingError = 'Please select a payment method.';
        elseif ($gender === 'male'   && $isReserved)      $bookingError = 'You cannot book Female Reserved Seats (S01-S22).';
        elseif ($gender === 'female' && !$isReserved)     $bookingError = 'You cannot book Male/General Reserved Seats (S23+).';

        $bookingCommitted = false;
        $bookingRef = '';

        if (!$bookingError && !$depTime) {
            $bookingError = 'The selected departure time is no longer available.';
        }

        if (!$bookingError) {
            cleanupExpiredSeatLocks($pdo, $routeId, $date, $depTime);
            $lockResult = createSeatLock($pdo, $busId, $routeId, $seat, $date, $depTime, (int)$_SESSION['user_id'], true);
            if (!$lockResult) {
                $bookingError = 'This seat reservation has expired or is no longer reserved for you. Please select another seat.';
            }
        }

        if (!$bookingError) {
            try {
                $pdo->beginTransaction();

                $lockBus = $pdo->prepare("SELECT id FROM buses WHERE id = ? FOR UPDATE");
                $lockBus->execute([$busId]);
                if (!$lockBus->fetch()) {
                    throw new Exception('Selected bus not found.');
                }

                $lockName = 'seat:' . (int)$busId . ':' . $date . ':' . $seat;
                $lockStmt = $pdo->prepare("SELECT GET_LOCK(?, 10)");
                $lockStmt->execute([$lockName]);
                $lockResult = (int)($lockStmt->fetchColumn() ?? 0);
                if ($lockResult !== 1) {
                    throw new Exception('Seat lock unavailable.');
                }

                $check = $pdo->prepare("SELECT id FROM bookings WHERE bus_id=? AND journey_date=? AND seat_number=? AND status IN ('confirmed','pending') FOR UPDATE");
                $check->execute([$busId, $date, $seat]);
                if ($check->fetch()) {
                    $bookingError = 'This seat is already booked. Please select another.';
                } else {
                    $lockCheck = $pdo->prepare("SELECT id FROM seat_locks WHERE bus_id = ? AND journey_date = ? AND seat_number = ? AND user_id = ? AND status = 'reserved' AND expires_at > NOW() FOR UPDATE");
                    $lockCheck->execute([$busId, $date, $seat, (int)$_SESSION['user_id']]);
                    if (!$lockCheck->fetch()) {
                        $bookingError = 'This seat reservation has expired. Please select another seat.';
                    } else {
                        $payStatus = ($payMethod === 'cash') ? 'pending' : 'completed';
                        $bookingRef = generateRef('KRB');
                        $pdo->prepare("
                            INSERT INTO bookings (booking_ref, user_id, route_id, bus_id, seat_number, journey_date,
                                                  departure_time, arrival_time, passenger_name, passenger_phone, passenger_cnic,
                                                  passenger_gender, fare, booking_time, timezone_name, status)
                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                        ")->execute([$bookingRef, $_SESSION['user_id'], $routeId, $busId, $seat, $date, $depTime, $arrTime,
                                     $pName, $pPhone, $pCnic, $gender, $fare, $bookingTime, $bookingTimezone, 'confirmed']);

                        $bookingId = $pdo->lastInsertId();
                        markSeatLockBooked($pdo, $busId, $seat, $date, $bookingRef, $depTime);
                        $payRef    = generateRef('PAY');
                        $pdo->prepare("
                            INSERT INTO payments (payment_ref, booking_id, user_id, amount, method, status)
                            VALUES (?,?,?,?,?,?)
                        ")->execute([$payRef, $bookingId, $_SESSION['user_id'], $fare, $payMethod, $payStatus]);

                        $pdo->commit();
                        $bookingCommitted = true;
                    }
                }

                $pdo->prepare("SELECT RELEASE_LOCK(?)")->execute([$lockName]);
            } catch (Throwable $e) {
                $pdo->prepare("SELECT RELEASE_LOCK(?)")->execute([$lockName ?? '']);
                $pdo->rollBack();
                $bookingError = 'We could not complete the booking due to a seat conflict. Please try again.';
            }
        }

        $isAjaxRequest = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
        if ($bookingCommitted) {
            if ($isAjaxRequest) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'booking_ref' => $bookingRef, 'redirect' => APP_URL . '/booking.php?success=' . $bookingRef]);
                exit;
            }
            releaseSeatLock($pdo, $busId, $seat, $date, (int)$_SESSION['user_id'], $depTime);
            redirect(APP_URL . '/booking.php?success=' . $bookingRef);
        }

        if ($isAjaxRequest && $bookingError) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $bookingError]);
            exit;
        }
    }
}

// Show ticket
if (isset($_GET['success'])) {
    $ref = sanitize($_GET['success']);
    $ticket = $pdo->prepare("
        SELECT bk.*, r.name AS route_name, r.base_fare,
               s1.name AS from_name, s2.name AS to_name,
               b.bus_number, b.model, b.ac,
               p.method AS payment_method, p.payment_ref
        FROM bookings bk
        JOIN routes r ON bk.route_id = r.id
        JOIN stations s1 ON r.from_station_id = s1.id
        JOIN stations s2 ON r.to_station_id = s2.id
        LEFT JOIN buses b ON bk.bus_id = b.id
        LEFT JOIN payments p ON p.booking_id = bk.id
        WHERE bk.booking_ref = ?
    ");
    $ticket->execute([$ref]);
    $ticket = $ticket->fetch();
    $step = 5;
}

require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<div class="container py-5" style="position:relative;z-index:1">

    <!-- Step Indicator -->
    <?php if ($step < 5): ?>
    <div class="d-flex justify-content-center mb-5">
        <?php
        $steps = ['Search', 'Select Bus', 'Choose Seat', 'Confirm'];
        foreach ($steps as $i => $label):
            $num = $i + 1;
            $active = $step >= $num;
        ?>
        <div class="d-flex align-items-center">
            <div style="width:36px;height:36px;border-radius:50%;
                        background:<?= $active ? 'var(--primary)' : 'var(--dark-3)' ?>;
                        display:flex;align-items:center;justify-content:center;
                        font-weight:700;font-size:.85rem;
                        border:2px solid <?= $active ? 'var(--primary)' : 'var(--glass-border)' ?>">
                <?= $num ?>
            </div>
            <span style="margin:0 8px;font-size:.85rem;color:<?= $active ? 'var(--text)' : 'var(--text-muted)' ?>"><?= $label ?></span>
            <?php if ($num < 4): ?>
                <div style="width:40px;height:2px;background:<?= $step > $num ? 'var(--primary)' : 'var(--dark-3)' ?>;margin-right:8px"></div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- STEP 1: Search Form -->
    <?php if ($step === 1): ?>
    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="booking-card">
                <h4 class="mb-4" style="font-weight:700"><i class="fas fa-search me-2" style="color:var(--primary)"></i>Search Buses</h4>
                <form method="GET">
                    <div class="mb-3">
                        <label class="form-label">From</label>
                        <select name="from" class="form-control-dark form-select" required>
                            <option value="">Select Departure</option>
                            <?php foreach ($stations as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">To</label>
                        <select name="to" class="form-control-dark form-select" required>
                            <option value="">Select Destination</option>
                            <?php foreach ($stations as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Journey Date</label>
                        <input type="date" name="date" class="form-control-dark form-control"
                               min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <button type="submit" class="btn-primary-red w-100" style="justify-content:center">
                        <i class="fas fa-search"></i> Search Buses
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- STEP 2: Bus Selection -->
    <?php elseif ($step === 2): ?>
    <h4 class="mb-4" style="font-weight:700">
        Available Buses
        <span style="color:var(--text-muted);font-size:1rem;font-weight:400"> — <?= date('d M Y', strtotime($date)) ?></span>
    </h4>
    <?php if (!$serviceCheck['open'] && $date === date('Y-m-d')): ?>
    <div class="alert-custom alert-danger mb-4" style="text-align:center;padding:24px">
        <i class="fas fa-bus-slash" style="font-size:2.5rem;display:block;margin-bottom:10px"></i>
        <strong style="font-size:1.1rem">Booking is closed for today.</strong><br><br>
        <?= $serviceCheck['message'] ?>
    </div>
    <?php elseif ($serviceCheck['open'] && $nextDeparture && $date === date('Y-m-d')): ?>
    <div class="alert-custom alert-success mb-4" style="padding:12px 18px">
        <i class="fas fa-clock me-2"></i>
        <strong>Next available bus departs at: <?= date('h:i A', strtotime($nextDeparture)) ?></strong>
        &nbsp;&mdash;&nbsp; Karachi time
    </div>
    <?php endif; ?>
    <?php if (empty($searchResults)): ?>
        <div class="text-center py-5">
            <i class="fas fa-bus-slash" style="font-size:3rem;color:var(--text-muted)"></i>
            <p class="mt-3" style="color:var(--text-muted)">No buses found for this route.</p>
            <a href="booking.php" class="btn-outline-red mt-2">Try Another Route</a>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($searchResults as $bus): ?>
            <div class="col-lg-6">
                <div class="glass-card">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h5 style="font-weight:700;margin:0"><?= htmlspecialchars($bus['from_name']) ?> → <?= htmlspecialchars($bus['to_name']) ?></h5>
                            <small style="color:var(--text-muted)"><?= htmlspecialchars($bus['name']) ?></small>
                        </div>
                        <strong style="color:var(--primary);font-size:1.2rem"><?= formatCurrency($bus['base_fare']) ?></strong>
                    </div>
                    <div class="d-flex gap-3 mb-3" style="font-size:.85rem;color:var(--text-muted)">
                        <span><i class="fas fa-bus me-1"></i><?= htmlspecialchars($bus['bus_number'] ?? 'N/A') ?></span>
                        <span><i class="fas fa-road me-1"></i><?= $bus['distance_km'] ?> km</span>
                        <span><i class="fas fa-clock me-1"></i><?= $bus['duration_minutes'] ?> min</span>
                        <?php if ($bus['ac']): ?><span><i class="fas fa-snowflake me-1" style="color:var(--info)"></i>AC</span><?php endif; ?>
                        <?php if ($bus['wifi']): ?><span><i class="fas fa-wifi me-1" style="color:var(--success)"></i>WiFi</span><?php endif; ?>
                    </div>
                    <?php if ($bus['bus_id']): ?>
                    <a href="booking.php?route=<?= $bus['id'] ?>&bus=<?= $bus['bus_id'] ?>&date=<?= urlencode($date) ?>"
                       class="btn-primary-red w-100" style="justify-content:center;<?= $bookingAllowed ? '' : 'opacity:.6;pointer-events:none' ?>"
                       <?= $bookingAllowed ? '' : 'aria-disabled="true" tabindex="-1"' ?>>
                        <i class="fas fa-chair"></i> Select Seats
                    </a>
                    <?php else: ?>
                    <button class="btn-outline-red w-100" disabled style="justify-content:center;opacity:.5">No Bus Assigned</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- STEP 3: Seat Selection -->
    <?php elseif ($step === 3 && $selectedRoute): ?>
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="booking-card">
                <h5 style="font-weight:700;margin-bottom:1.5rem">
                    <i class="fas fa-chair me-2" style="color:var(--primary)"></i>Select Your Seat
                </h5>
                <!-- Bus Front -->
                <div class="text-center mb-3">
                    <div style="background:var(--dark-3);border-radius:8px;padding:8px;display:inline-block;font-size:.8rem;color:var(--text-muted)">
                        <i class="fas fa-steering-wheel me-1"></i> Driver
                    </div>
                </div>
                <?php
                $capacity  = $selectedRoute['capacity'];
                $totalRows = ceil($capacity / 4);
                ?>
                <div class="seat-map" id="seatMap">
                    <?php
                    for ($r = 1; $r <= $totalRows; $r++):
                        $seatNums = [($r-1)*4+1, ($r-1)*4+2, null, ($r-1)*4+3, ($r-1)*4+4];
                    ?>
                    <div class="seat-row justify-content-center">
                        <?php foreach ($seatNums as $sn):
                            if ($sn === null): ?>
                                <div class="seat-aisle"></div>
                            <?php elseif ($sn <= $capacity):
                                $seatLabel  = 'S' . str_pad($sn, 2, '0', STR_PAD_LEFT);
                                $isBooked   = in_array($seatLabel, $bookedSeats);
                                $isReserved = in_array($seatLabel, $reservedSeats ?? []);
                                $isFemale   = ($sn >= 1  && $sn <= 22);
                                $seatClass  = ($isBooked || $isReserved) ? 'seat-booked' : ($isFemale ? 'seat-female' : 'seat-general');
                                $seatTitle  = $isBooked ? 'Booked' : ($isReserved ? 'Reserved' : ($isFemale ? 'Female Reserved' : 'General Seat'));
                            ?>
                                <div class="seat <?= $seatClass ?>"
                                     data-seat="<?= $seatLabel ?>"
                                     data-reserved="<?= $isFemale ? '1' : '0' ?>"
                                     title="<?= $seatTitle ?>"
                                     <?= ($isBooked || $isReserved) ? 'style="pointer-events:none;cursor:not-allowed"' : '' ?>>
                                    <?= $seatLabel ?>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <?php endfor; ?>
                </div>
                <div class="d-flex gap-3 mt-3 justify-content-center flex-wrap" style="font-size:.78rem">
                    <span><span class="legend-box" style="background:#ff69b4;border-color:#c2185b"></span> Female Reserved (S01-S22)</span>
                    <span><span class="legend-box" style="background:#4da6ff;border-color:#1565c0"></span> General (S23+)</span>
                    <span><span class="legend-box" style="background:#198754;border-color:#145c38"></span> Selected</span>
                    <span><span class="legend-box" style="background:#dc3545;border-color:#a71d2a"></span> Booked</span>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="booking-card">
                <h5 style="font-weight:700;margin-bottom:1.5rem">
                    <i class="fas fa-user me-2" style="color:var(--primary)"></i>Passenger Details
                </h5>
                <?php if (!$bookingAllowed): ?>
                <div class="alert-custom alert-danger mb-3" style="text-align:center;padding:20px">
                    <i class="fas fa-bus-slash" style="font-size:2rem;display:block;margin-bottom:8px"></i>
                    <strong>Booking is closed for today.</strong><br>
                    <small><?= $bookingWindowMessage ?: getBookingHoursMessage() ?></small>
                </div>
                <?php endif; ?>
                <?php if (isset($bookingError)): ?>
                    <div class="alert-custom alert-danger mb-3"><i class="fas fa-exclamation-circle"></i> <?= $bookingError ?></div>
                <?php endif; ?>
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="route_id" value="<?= $routeId ?>">
                    <input type="hidden" name="bus_id" value="<?= $busId ?>">
                    <input type="hidden" name="journey_date" value="<?= htmlspecialchars($date) ?>">
                    <input type="hidden" name="fare" value="<?= $selectedRoute['base_fare'] ?>">
                    <input type="hidden" name="departure_time" value="<?= htmlspecialchars($nextDeparture ?? '') ?>">
                    <input type="hidden" name="seat_number" id="selected_seat" required>
                    <input type="hidden" name="confirm_booking" value="1">
                    <input type="hidden" name="passenger_gender" id="gender_hidden">
                    <div id="reservationTimer" style="color:var(--primary);font-weight:600;margin-bottom:1rem"></div>

                    <div class="mb-3 p-3" style="background:var(--dark-3);border-radius:8px">
                        <div class="d-flex justify-content-between">
                            <span style="color:var(--text-muted)">Route:</span>
                            <strong><?= htmlspecialchars($selectedRoute['from_name']) ?> → <?= htmlspecialchars($selectedRoute['to_name']) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mt-1">
                            <span style="color:var(--text-muted)">Bus:</span>
                            <strong><?= htmlspecialchars($selectedRoute['bus_number']) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mt-1">
                            <span style="color:var(--text-muted)">Date:</span>
                            <strong><?= date('d M Y', strtotime($date)) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mt-1">
                            <span style="color:var(--text-muted)">Fare:</span>
                            <strong style="color:var(--primary)"><?= formatCurrency($selectedRoute['base_fare']) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mt-1">
                            <span style="color:var(--text-muted)">Selected Seat:</span>
                            <strong id="seatDisplay" style="color:var(--primary)">None</strong>
                        </div>
                        <div class="d-flex justify-content-between mt-1">
                            <span style="color:var(--text-muted)">Departure:</span>
                            <strong><?= $nextDeparture ? date('h:i A', strtotime($nextDeparture)) : 'Unavailable' ?></strong>
                        </div>
                        <?php if (!empty($availableDepartures)): ?>
                        <div class="mt-2" style="font-size:.8rem;color:var(--text-muted)">
                            Available departures: <?= implode(', ', array_map(fn($item) => date('h:i A', strtotime($item['time'])), $availableDepartures)) ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Gender</label>
                        <div class="d-flex gap-3">
                            <?php foreach (['male' => '👨 Male', 'female' => '👩 Female'] as $val => $lbl): ?>
                            <label style="cursor:pointer;flex:1">
                                <input type="radio" name="gender_ui" value="<?= $val ?>" class="gender-radio" style="display:none">
                                <span class="gender-btn" style="display:block;text-align:center;padding:9px;border-radius:8px;
                                      border:1.5px solid var(--glass-border);font-size:.88rem;transition:.2s">
                                    <?= $lbl ?>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Passenger Name</label>
                        <input type="text" name="passenger_name" class="form-control-dark form-control"
                               value="<?= isLoggedIn() ? htmlspecialchars($_SESSION['user_name']) : '' ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="passenger_phone" class="form-control-dark form-control"
                               placeholder="03XXXXXXXXX" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">CNIC (Optional)</label>
                        <input type="text" name="passenger_cnic" class="form-control-dark form-control"
                               placeholder="XXXXX-XXXXXXX-X">
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Payment Method</label>
                        <div class="d-flex gap-2 flex-wrap">
                            <?php foreach (['cash'=>'Cash','card'=>'Card','jazzcash'=>'JazzCash','easypaisa'=>'EasyPaisa'] as $val => $label): ?>
                            <label style="cursor:pointer">
                                <input type="radio" name="payment_method" value="<?= $val ?>" style="display:none" class="pay-radio">
                                <span class="pay-btn" style="display:block;padding:8px 16px;border-radius:8px;
                                      border:1px solid var(--glass-border);font-size:.85rem;transition:.2s">
                                    <?= $label ?>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                                    <div id="genderSeatError" style="display:none" class="alert-custom alert-danger mb-3"></div>
                    <button type="submit" class="btn-primary-red w-100" style="justify-content:center;padding:13px" id="confirmBtn" <?= $bookingAllowed ? '' : 'disabled' ?>>
                        <i class="fas fa-check-circle"></i> Confirm Booking
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- STEP 5: Ticket -->
    <?php elseif ($step === 5 && $ticket):
        $isCancelled = ($ticket['status'] === 'cancelled');
        $statusCls   = match($ticket['status']) {
            'confirmed' => 'badge-active',
            'pending'   => 'badge-pending',
            'cancelled' => 'badge-danger',
            default     => 'badge-inactive'
        };
    ?>
    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="text-center mb-4">
                <div style="width:70px;height:70px;background:rgba(46,204,113,0.1);border-radius:50%;
                            display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:2rem;color:var(--success)">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h3 style="font-weight:800">Booking Confirmed!</h3>
                <p style="color:var(--text-muted)">Your ticket has been booked successfully.</p>
            </div>

            <?php echo renderTicketCard($ticket, $isCancelled, $statusCls); ?>
            <?php echo renderTicketActions((int)$ticket['id'], $ticket['booking_ref'], true, $ticket['status']); ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>

<?php
/* Inject ticket scripts only on step 5 */
if ($step === 5 && $ticket) {
    require_once 'includes/ticket_helpers.php';
    echo ticketScripts($ticket);
}
?>

<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<!-- Payment Modals -->
<!-- JazzCash Modal -->
<div class="modal fade" id="jazzModal" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px;overflow:hidden">
      <div class="modal-header" style="background:#a50034;color:#fff;border:none">
        <h5 class="modal-title fw-bold"><i class="fas fa-mobile-alt me-2"></i>JazzCash Payment</h5>
      </div>
      <div class="modal-body p-4">
        <p class="text-muted mb-3">Enter your JazzCash mobile number to proceed.</p>
        <input type="text" id="jazzNum" class="form-control mb-3" placeholder="03XXXXXXXXX">
        <input type="text" id="jazzPin" class="form-control" placeholder="4-digit MPIN">
      </div>
      <div class="modal-footer border-0">
        <button class="btn btn-secondary" onclick="cancelPayment('jazzModal')">Cancel</button>
        <button class="btn btn-danger fw-bold" onclick="confirmPayment('jazzModal')">Pay Now</button>
      </div>
    </div>
  </div>
</div>

<!-- EasyPaisa Modal -->
<div class="modal fade" id="easyModal" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px;overflow:hidden">
      <div class="modal-header" style="background:#3c8c3c;color:#fff;border:none">
        <h5 class="modal-title fw-bold"><i class="fas fa-wallet me-2"></i>EasyPaisa Payment</h5>
      </div>
      <div class="modal-body p-4">
        <p class="text-muted mb-3">Enter your EasyPaisa account number.</p>
        <input type="text" id="easyNum" class="form-control mb-3" placeholder="03XXXXXXXXX">
        <input type="text" id="easyPin" class="form-control" placeholder="4-digit PIN">
      </div>
      <div class="modal-footer border-0">
        <button class="btn btn-secondary" onclick="cancelPayment('easyModal')">Cancel</button>
        <button class="btn btn-success fw-bold" onclick="confirmPayment('easyModal')">Pay Now</button>
      </div>
    </div>
  </div>
</div>

<!-- Card Modal -->
<div class="modal fade" id="cardModal" tabindex="-1" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px;overflow:hidden">
      <div class="modal-header" style="background:#1a237e;color:#fff;border:none">
        <h5 class="modal-title fw-bold"><i class="fas fa-credit-card me-2"></i>Card Payment</h5>
      </div>
      <div class="modal-body p-4">
        <input type="text" id="cardNum" class="form-control mb-3" placeholder="Card Number (16 digits)" maxlength="19">
        <div class="row g-2">
          <div class="col-6"><input type="text" id="cardExp" class="form-control" placeholder="MM/YY" maxlength="5"></div>
          <div class="col-6"><input type="text" id="cardCvv" class="form-control" placeholder="CVV" maxlength="3"></div>
        </div>
      </div>
      <div class="modal-footer border-0">
        <button class="btn btn-secondary" onclick="cancelPayment('cardModal')">Cancel</button>
        <button class="btn fw-bold" style="background:#1a237e;color:#fff" onclick="confirmPayment('cardModal')">Pay Now</button>
      </div>
    </div>
  </div>
</div>

<style>
/* Seat colors */
.seat { display:inline-flex;align-items:center;justify-content:center;
        width:44px;height:38px;border-radius:8px;font-size:.72rem;
        font-weight:700;cursor:pointer;border:2px solid transparent;
        transition:transform .15s,box-shadow .15s;user-select:none; }
.seat:hover:not(.seat-booked) { transform:scale(1.08);box-shadow:0 4px 12px rgba(0,0,0,.2); }
.seat-female  { background:#ff69b4;border-color:#c2185b;color:#fff; }
.seat-general { background:#4da6ff;border-color:#1565c0;color:#fff; }
.seat-booked  { background:#dc3545 !important;border-color:#a71d2a !important;color:#fff !important;
                opacity:.85;pointer-events:none;cursor:not-allowed; }
.seat.selected { background:#198754 !important;border-color:#145c38 !important;color:#fff !important;
                 box-shadow:0 0 0 3px rgba(25,135,84,.35); }
.legend-box { display:inline-block;width:13px;height:13px;border-radius:3px;
              border:2px solid;vertical-align:middle;margin-right:3px; }
</style>

<script>
const FEMALE_MAX = 22; // S01-S22 = female, S23+ = male
const bookingOpen = <?= json_encode($bookingAllowed) ?>;
const bookingClosedMessage = <?= json_encode($bookingWindowMessage ?: getBookingHoursMessage()) ?>;
let paymentConfirmed = false;

/* ── Gender selection ─────────────────────────────────── */
document.querySelectorAll('.gender-radio').forEach(r => {
    r.addEventListener('change', function () {
        document.querySelectorAll('.gender-btn').forEach(b => {
            b.style.borderColor = 'var(--glass-border)';
            b.style.background  = 'transparent';
            b.style.color       = 'var(--text)';
        });
        this.nextElementSibling.style.borderColor = 'var(--primary)';
        this.nextElementSibling.style.background  = 'rgba(230,57,70,0.1)';
        this.nextElementSibling.style.color        = 'var(--primary)';
        document.getElementById('gender_hidden').value = this.value;
        clearSeat();
        validate();
    });
});

function clearSeat() {
    document.querySelectorAll('.seat.selected').forEach(s => s.classList.remove('selected'));
    document.getElementById('selected_seat').value = '';
    document.getElementById('seatDisplay').textContent = 'None';
    if (currentReservedSeat) {
        releaseCurrentSeatLock();
    }
}

/* ── Seat click ───────────────────────────────────────── */
const lockRouteId = <?= json_encode($routeId ?? 0) ?>;
const lockBusId = <?= json_encode($busId ?? 0) ?>;
const lockJourneyDate = <?= json_encode($date ?? '') ?>;
let currentReservedSeat = null;
let reservationExpiresAt = null;
let reservationTimerInterval = null;

function startReservationTimer(expiresAt) {
    clearReservationTimer();
    reservationExpiresAt = new Date(expiresAt);
    reservationTimerInterval = setInterval(() => {
        const delta = Math.max(0, reservationExpiresAt - new Date());
        const minutes = Math.floor(delta / 60000);
        const seconds = Math.floor((delta % 60000) / 1000).toString().padStart(2, '0');
        document.getElementById('reservationTimer').textContent = `Reservation expires in ${minutes}:${seconds}`;
        if (delta <= 0) {
            clearReservationTimer();
            if (currentReservedSeat) {
                releaseCurrentSeatLock();
                Swal.fire({ icon:'warning', title:'Reservation Expired', text:'Your seat reservation has expired.', confirmButtonColor:'#dc3545' });
            }
        }
    }, 1000);
}

function clearReservationTimer() {
    if (reservationTimerInterval) {
        clearInterval(reservationTimerInterval);
        reservationTimerInterval = null;
    }
    document.getElementById('reservationTimer').textContent = '';
}

function releaseCurrentSeatLock() {
    if (!currentReservedSeat) return;
    const csrfToken = document.querySelector('[name=csrf_token]')?.value || '';
    const departureTime = document.querySelector('[name=departure_time]')?.value || '';
    const formData = new FormData();
    formData.append('bus_id', lockBusId);
    formData.append('seat_number', currentReservedSeat);
    formData.append('journey_date', lockJourneyDate);
    formData.append('departure_time', departureTime);
    formData.append('csrf_token', csrfToken);

    fetch('ajax/release_seat_lock.php', {
        method: 'POST',
        body: formData,
        keepalive: true,
    });
    currentReservedSeat = null;
    clearReservationTimer();
}

function reserveSeatOnServer(seatLabel, seatElement) {
    const csrfToken = document.querySelector('[name=csrf_token]')?.value || '';
    const departureTime = document.querySelector('[name=departure_time]')?.value || '';
    const formData = new FormData();

    formData.append('route_id', lockRouteId);
    formData.append('bus_id', lockBusId);
    formData.append('journey_date', lockJourneyDate);
    formData.append('departure_time', departureTime);
    formData.append('seat_number', seatLabel);
    formData.append('csrf_token', csrfToken);

    fetch('ajax/seat_lock.php', {
        method: 'POST',
        body: formData,
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) {
            Swal.fire({
                icon:'error',
                title:'Seat Reservation Failed',
                text: data.error || 'This seat cannot be reserved at the moment.',
                confirmButtonColor:'#dc3545'
            });
            refreshSeatStatus();
            return;
        }

        if (currentReservedSeat && currentReservedSeat !== seatLabel) {
            releaseCurrentSeatLock();
        }

        currentReservedSeat = seatLabel;
        document.querySelectorAll('.seat.selected').forEach(s => s.classList.remove('selected'));
        seatElement.classList.add('selected');
        document.getElementById('selected_seat').value = seatLabel;
        document.getElementById('seatDisplay').textContent = seatLabel;
        document.getElementById('reservationTimer').textContent = '';
        startReservationTimer(data.expires_at);
        hideError();
        validate();
    })
    .catch(() => {
        Swal.fire({
            icon:'error',
            title:'Network Error',
            text:'Unable to reserve seat. Please try again.',
            confirmButtonColor:'#dc3545'
        });
    });
}

window.addEventListener('pagehide', () => {
    releaseCurrentSeatLock();
});

window.addEventListener('beforeunload', () => {
    releaseCurrentSeatLock();
});

document.querySelectorAll('.seat:not(.seat-booked)').forEach(seat => {
    seat.addEventListener('click', function () {
        const gender   = document.getElementById('gender_hidden').value;
        const reserved = this.dataset.reserved === '1'; // 1=female seat

        if (!bookingOpen) {
            Swal.fire({ icon:'warning', title:'Booking Closed', text: bookingClosedMessage, confirmButtonColor:'#dc3545' });
            return;
        }
        if (!gender) {
            Swal.fire({ icon:'warning', title:'Select Gender', text:'Please select your gender first.', confirmButtonColor:'#dc3545' });
            return;
        }
        if (gender === 'male' && reserved) {
            Swal.fire({ icon:'error', title:'Not Allowed', text:'You cannot book Female Reserved Seats.', confirmButtonColor:'#dc3545' });
            return;
        }
        if (gender === 'female' && !reserved) {
            Swal.fire({ icon:'error', title:'Not Allowed', text:'You cannot book Male/General Reserved Seats.', confirmButtonColor:'#dc3545' });
            return;
        }

        reserveSeatOnServer(this.dataset.seat, this);
    });
});

/* ── Validate all fields ──────────────────────────────── */
function validate() {
    const ok = document.getElementById('gender_hidden').value &&
               document.getElementById('selected_seat').value &&
               (document.querySelector('[name=passenger_name]')?.value.trim()) &&
               (document.querySelector('[name=passenger_phone]')?.value.trim()) &&
               document.querySelector('.pay-radio:checked');
    document.getElementById('confirmBtn').disabled = !ok || !bookingOpen;
}
function showError(msg) {
    const el = document.getElementById('genderSeatError');
    el.textContent = msg; el.style.display = 'block';
    document.getElementById('confirmBtn').disabled = true;
}
function hideError() { document.getElementById('genderSeatError').style.display = 'none'; }

document.querySelector('[name=passenger_name]')?.addEventListener('input', validate);
document.querySelector('[name=passenger_phone]')?.addEventListener('input', validate);

/* ── Payment method highlight ─────────────────────────── */
document.querySelectorAll('.pay-radio').forEach(r => {
    r.addEventListener('change', function () {
        document.querySelectorAll('.pay-btn').forEach(b => {
            b.style.borderColor = 'var(--glass-border)';
            b.style.background  = 'transparent';
            b.style.color       = 'var(--text)';
        });
        this.nextElementSibling.style.borderColor = 'var(--primary)';
        this.nextElementSibling.style.background  = 'rgba(230,57,70,0.1)';
        this.nextElementSibling.style.color        = 'var(--primary)';
        validate();
    });
});
document.querySelector('.pay-radio')?.click();

/* ── Form submit: open payment modal if needed ────────── */
document.querySelector('form[method="POST"]')?.addEventListener('submit', function(e) {
    if (!bookingOpen) {
        e.preventDefault();
        showError(bookingClosedMessage);
        return;
    }

    const gender = document.getElementById('gender_hidden').value;
    const seat   = document.getElementById('selected_seat').value;
    const name   = document.querySelector('[name=passenger_name]').value.trim();
    const phone  = document.querySelector('[name=passenger_phone]').value.trim();
    const pay    = document.querySelector('.pay-radio:checked')?.value;

    if (!gender)                         { e.preventDefault(); showError('Please select your gender.'); return; }
    if (!seat)                           { e.preventDefault(); showError('Please select a seat.'); return; }
    if (!name)                           { e.preventDefault(); showError('Passenger name is required.'); return; }
    if (!/^03[0-9]{9}$/.test(phone))    { e.preventDefault(); showError('Enter valid phone: 03XXXXXXXXX'); return; }
    if (!pay)                            { e.preventDefault(); showError('Please select a payment method.'); return; }

    // Cash: submit directly
    if (pay === 'cash') return;

    // Non-cash: show modal first, submit after confirmation
    if (!paymentConfirmed) {
        e.preventDefault();
        const modals = { jazzcash:'jazzModal', easypaisa:'easyModal', card:'cardModal' };
        const modalId = modals[pay];
        if (modalId) new bootstrap.Modal(document.getElementById(modalId)).show();
    }
});

/* ── Payment modal confirm/cancel ─────────────────────── */
function confirmPayment(modalId) {
    const modal = bootstrap.Modal.getInstance(document.getElementById(modalId));

    // Basic validation per modal
    if (modalId === 'jazzModal') {
        const n = document.getElementById('jazzNum').value.trim();
        const p = document.getElementById('jazzPin').value.trim();
        if (!/^03[0-9]{9}$/.test(n) || p.length < 4) {
            Swal.fire({ icon:'warning', title:'Invalid Details', text:'Enter valid mobile number and 4-digit MPIN.', confirmButtonColor:'#dc3545' }); return;
        }
    } else if (modalId === 'easyModal') {
        const n = document.getElementById('easyNum').value.trim();
        const p = document.getElementById('easyPin').value.trim();
        if (!/^03[0-9]{9}$/.test(n) || p.length < 4) {
            Swal.fire({ icon:'warning', title:'Invalid Details', text:'Enter valid account number and PIN.', confirmButtonColor:'#dc3545' }); return;
        }
    } else if (modalId === 'cardModal') {
        const n = document.getElementById('cardNum').value.replace(/\s/g,'');
        const e = document.getElementById('cardExp').value.trim();
        const c = document.getElementById('cardCvv').value.trim();
        if (n.length < 16 || !/^\d{2}\/\d{2}$/.test(e) || c.length < 3) {
            Swal.fire({ icon:'warning', title:'Invalid Card', text:'Enter valid card number, expiry (MM/YY) and CVV.', confirmButtonColor:'#dc3545' }); return;
        }
    }

    modal.hide();
    paymentConfirmed = true;
    Swal.fire({ icon:'success', title:'Payment Verified', text:'Completing your booking...', timer:1200, showConfirmButton:false })
        .then(() => document.querySelector('form[method="POST"]').submit());
}

function cancelPayment(modalId) {
    bootstrap.Modal.getInstance(document.getElementById(modalId)).hide();
    Swal.fire({ icon:'info', title:'Payment Cancelled', text:'Please select a different payment method.', confirmButtonColor:'#dc3545' });
}

/* ── Card number auto-format ──────────────────────────── */
document.getElementById('cardNum')?.addEventListener('input', function() {
    this.value = this.value.replace(/\D/g,'').replace(/(\d{4})/g,'$1 ').trim().slice(0,19);
});

let lastSeatChange = 0;

function refreshSeatStatus() {
    const busId = <?= json_encode((int)($busId ?? 0)) ?>;
    const journeyDate = <?= json_encode($date ?? '') ?>;
    const departureTime = document.querySelector('[name=departure_time]')?.value || '';
    if (!busId || !journeyDate || !departureTime) return;

    const url = `ajax/booked_seats.php?bus_id=${busId}&date=${encodeURIComponent(journeyDate)}&departure_time=${encodeURIComponent(departureTime)}&t=${Date.now()}`;
    fetch(url)
        .then(response => response.json())
        .then(data => {
            const bookedSeats = new Set(data.seats || []);
            const reservedSeats = new Set(data.reserved_seats || []);
            document.querySelectorAll('.seat').forEach(seat => {
                const seatName = seat.dataset.seat;
                const isBooked = bookedSeats.has(seatName);
                const isReserved = reservedSeats.has(seatName);
                const isSelected = seat.classList.contains('selected');
                const isMyReserved = seatName === currentReservedSeat;

                seat.classList.remove('seat-booked', 'seat-female', 'seat-general');
                if (isBooked || (isReserved && !isMyReserved)) {
                    seat.classList.add('seat-booked');
                    if (isSelected) seat.classList.remove('selected');
                    seat.title = isBooked ? 'Booked' : 'Reserved';
                    seat.style.pointerEvents = 'none';
                    seat.style.cursor = 'not-allowed';
                } else if (isMyReserved) {
                    seat.classList.add('seat-booked');
                    seat.classList.add('selected');
                    seat.title = 'Reserved';
                    seat.style.pointerEvents = 'none';
                    seat.style.cursor = 'not-allowed';
                } else {
                    seat.classList.add(seat.dataset.reserved === '1' ? 'seat-female' : 'seat-general');
                    if (isSelected) seat.classList.add('selected');
                    seat.title = seat.dataset.reserved === '1' ? 'Female Reserved' : 'General Seat';
                    seat.style.pointerEvents = '';
                    seat.style.cursor = '';
                }
            });

            if (currentReservedSeat && !reservedSeats.has(currentReservedSeat)) {
                clearSeat();
            }

            if (bookingOpen) {
                setTimeout(refreshSeatStatus, 3000);
            }
        })
        .catch(() => {
            if (bookingOpen) {
                setTimeout(refreshSeatStatus, 5000);
            }
        });
}

if (bookingOpen) {
    refreshSeatStatus();
}
</script>
