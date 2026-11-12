<?php
require_once '../includes/config.php';
require_once '../includes/session.php';

// Already logged in as driver?
if (!empty($_SESSION['driver_token'])) {
    header('Location: ' . APP_URL . '/driver/portal.php');
    exit;
}

$step  = 1; // 1 = enter gmail, 2 = enter OTP
$error = '';
$csrfValid = $_SERVER['REQUEST_METHOD'] !== 'POST' || verifyCSRF($_POST['csrf_token'] ?? '');
if (!$csrfValid) {
    $error = 'Session expired. Please reload and try again.';
    $step = (($_POST['step'] ?? '') === '2') ? 2 : 1;
}

// ── Step 1: Submit Gmail ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrfValid && ($_POST['step'] ?? '') === '1') {
    $gmail = strtolower(trim($_POST['gmail'] ?? ''));
    if (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid Gmail address.';
    } else {
        $acc = $pdo->prepare("SELECT da.*, d.name AS driver_name
                               FROM driver_accounts da
                               JOIN drivers d ON da.driver_id = d.id
                               WHERE da.gmail = ?");
        $acc->execute([$gmail]);
        $acc = $acc->fetch();

        if (!$acc) {
            $error = 'This Gmail is not registered. Ask your admin to assign you first.';
        } elseif (!$acc['otp_code'] || strtotime($acc['otp_expires']) < time()) {
            $error = 'Your OTP has expired or was not sent. Ask admin to re-assign.';
        } else {
            $_SESSION['driver_gmail_pending'] = $gmail;
            $step = 2;
        }
    }
}

// ── Step 2: Verify OTP ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrfValid && ($_POST['step'] ?? '') === '2') {
    $gmail = $_SESSION['driver_gmail_pending'] ?? '';
    $otp   = trim($_POST['otp'] ?? '');

    if (!$gmail || !$otp) {
        $error = 'Session expired. Start again.';
        $step  = 1;
    } else {
        $acc = $pdo->prepare("SELECT da.*, d.name AS driver_name
                               FROM driver_accounts da
                               JOIN drivers d ON da.driver_id = d.id
                               WHERE da.gmail = ?");
        $acc->execute([$gmail]);
        $acc = $acc->fetch();

        if (!$acc) {
            $error = 'Account not found.'; $step = 1;
        } elseif ((int)($acc['otp_attempts'] ?? 0) >= 5 || strtotime($acc['otp_expires']) < time()) {
            $error = 'OTP expired. Ask admin to re-assign.'; $step = 1;
        } elseif ($acc['otp_code'] !== $otp) {
            $pdo->prepare("UPDATE driver_accounts
                           SET otp_code = IF(otp_attempts >= 4, NULL, otp_code),
                               otp_expires = IF(otp_attempts >= 4, NULL, otp_expires),
                               otp_attempts = LEAST(otp_attempts + 1, 5)
                           WHERE gmail = ?")
                ->execute([$gmail]);
            $error = ((int)($acc['otp_attempts'] ?? 0) >= 4)
                ? 'Too many incorrect attempts. Ask admin to send a new OTP.'
                : 'Incorrect OTP. Try again.';
            $step = 2;
        } else {
            // OTP correct — create session token
            $token = bin2hex(random_bytes(32));
            session_regenerate_id(true);
            $pdo->prepare("UPDATE driver_accounts
                           SET otp_verified=1, otp_attempts=0, session_token=?, is_online=1, last_seen=NOW(),
                               otp_code=NULL, otp_expires=NULL
                           WHERE gmail=?")
                ->execute([$token, $gmail]);

            $_SESSION['driver_token']  = $token;
            $_SESSION['driver_id']     = $acc['driver_id'];
            $_SESSION['driver_name']   = $acc['driver_name'];
            $_SESSION['driver_gmail']  = $gmail;
            unset($_SESSION['driver_gmail_pending']);

            header('Location: ' . APP_URL . '/driver/portal.php');
            exit;
        }
    }
}

// Restore step from session if coming back
if (empty($_POST) && !empty($_SESSION['driver_gmail_pending'])) {
    $step = 2;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Driver Portal — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
    body { min-height: 100vh; display: flex; align-items: center; justify-content: center; }
    .portal-card {
        width: 100%; max-width: 420px;
        background: var(--bg);
        border: 1px solid var(--glass-border);
        border-radius: 20px;
        padding: 2.5rem 2rem;
        box-shadow: 0 20px 60px rgba(0,0,0,.15);
        position: relative; overflow: hidden;
    }
    .portal-card::before {
        content: '';
        position: absolute; top: 0; left: 0; right: 0; height: 4px;
        background: linear-gradient(90deg, #EF4444, #FF6B3D);
    }
    .otp-inputs { display: flex; gap: 10px; justify-content: center; margin: 1.5rem 0; }
    .otp-box {
        width: 48px; height: 56px;
        text-align: center; font-size: 1.5rem; font-weight: 800;
        background: var(--bg-alt); border: 2px solid var(--glass-border);
        border-radius: 12px; color: var(--text); outline: none;
        transition: border-color .2s;
    }
    .otp-box:focus { border-color: #EF4444; box-shadow: 0 0 0 3px rgba(239,68,68,.15); }
    .fc { background: var(--bg-alt); border: 1.5px solid var(--glass-border); border-radius: 10px;
          padding: 12px 16px; font-size: .92rem; color: var(--text); width: 100%; outline: none;
          transition: border-color .2s; font-family: inherit; }
    .fc:focus { border-color: #EF4444; box-shadow: 0 0 0 3px rgba(239,68,68,.1); }
    </style>
</head>
<body>
<div id="particles-bg"></div>

<div class="portal-card" style="position:relative;z-index:1;margin:20px">
    <!-- Logo -->
    <div class="text-center mb-4">
        <div style="width:56px;height:56px;border-radius:14px;background:linear-gradient(135deg,#EF4444,#FF6B3D);
                    display:flex;align-items:center;justify-content:center;margin:0 auto 12px;
                    box-shadow:0 8px 24px rgba(239,68,68,.35)">
            <i class="fas fa-bus" style="color:#fff;font-size:1.4rem"></i>
        </div>
        <h5 style="font-weight:800;margin:0">Driver Portal</h5>
        <small style="color:var(--text-muted)">KarachiRedBus — GPS Tracking</small>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-danger mb-3" style="border-radius:10px;font-size:.85rem">
        <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <?php if ($step === 1): ?>
    <!-- Step 1: Gmail -->
    <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="step" value="1">
        <div class="mb-3">
            <label style="font-size:.78rem;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:6px">Your Gmail Address</label>
            <input type="email" name="gmail" class="fc" required
                   placeholder="yourname@gmail.com"
                   value="<?= htmlspecialchars($_POST['gmail'] ?? '') ?>">
        </div>
        <button type="submit" class="btn-primary-red w-100" style="justify-content:center;padding:12px;margin-top:.5rem">
            <i class="fas fa-paper-plane me-2"></i>Send OTP
        </button>
    </form>

    <?php else: ?>
    <!-- Step 2: OTP -->
    <div class="text-center mb-3">
        <div style="font-size:.88rem;color:var(--text-muted)">
            OTP sent to <strong style="color:var(--text)"><?= htmlspecialchars($_SESSION['driver_gmail_pending'] ?? '') ?></strong>
        </div>
        <div style="font-size:.8rem;color:var(--text-muted);margin-top:4px">Check your inbox (and spam folder)</div>
    </div>

    <form method="POST" id="otpForm">
        <?= csrfField() ?>
        <input type="hidden" name="step" value="2">
        <input type="hidden" name="otp" id="otpHidden">

        <div class="otp-inputs">
            <?php for ($i = 0; $i < 6; $i++): ?>
            <input type="text" class="otp-box" maxlength="1" inputmode="numeric" pattern="[0-9]"
                   id="otp<?= $i ?>" autocomplete="off">
            <?php endfor; ?>
        </div>

        <button type="submit" class="btn-primary-red w-100" style="justify-content:center;padding:12px">
            <i class="fas fa-check-circle me-2"></i>Verify OTP
        </button>
    </form>

    <div class="text-center mt-3">
        <a href="<?= APP_URL ?>/driver/" style="color:var(--text-muted);font-size:.82rem;text-decoration:none">
            <i class="fas fa-arrow-left me-1"></i>Use different Gmail
        </a>
    </div>
    <?php endif; ?>
</div>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
// OTP box auto-advance
document.querySelectorAll('.otp-box').forEach((box, i, boxes) => {
    box.addEventListener('input', () => {
        box.value = box.value.replace(/\D/g, '').slice(-1);
        if (box.value && i < boxes.length - 1) boxes[i + 1].focus();
        // Auto-submit when all filled
        const val = [...boxes].map(b => b.value).join('');
        if (val.length === 6) {
            document.getElementById('otpHidden').value = val;
            document.getElementById('otpForm').submit();
        }
    });
    box.addEventListener('keydown', e => {
        if (e.key === 'Backspace' && !box.value && i > 0) boxes[i - 1].focus();
    });
    box.addEventListener('paste', e => {
        const paste = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g,'');
        [...paste.slice(0,6)].forEach((ch, j) => { if (boxes[j]) boxes[j].value = ch; });
        document.getElementById('otpHidden').value = paste.slice(0,6);
        if (paste.length >= 6) document.getElementById('otpForm').submit();
        e.preventDefault();
    });
});
</script>
</body>
</html>
