<?php
/**
 * KarachiRedBus Mailer — PHPMailer + Gmail SMTP (App Password)
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/phpmailer/Exception.php';
require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';

// ── Load .env ─────────────────────────────────────────────────
function loadEnv(string $path): void {
    if (!file_exists($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (!str_contains($line, '=')) continue;
        [$key, $val] = array_map('trim', explode('=', $line, 2));
        if (!empty($key)) putenv("$key=$val");
    }
}
loadEnv(__DIR__ . '/../.env');

// ── Log helper ────────────────────────────────────────────────
function mailLog(string $msg): void {
    $logFile = __DIR__ . '/../logs/mail.log';
    if (!is_dir(dirname($logFile))) mkdir(dirname($logFile), 0755, true);
    file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
}

/**
 * Send OTP email via Gmail SMTP (App Password).
 *
 * @return true|string  true on success, PHPMailer ErrorInfo string on failure
 */
function sendOtpEmail(string $toEmail, string $driverName, string $otp): true|string {

    $smtpHost = getenv('SMTP_HOST')     ?: 'smtp.gmail.com';
    $smtpPort = (int)(getenv('SMTP_PORT') ?: 587);
    $smtpUser = getenv('SMTP_USERNAME') ?: '';
    $smtpPass = getenv('SMTP_PASSWORD') ?: '';
    $fromName = getenv('SMTP_FROM_NAME') ?: 'KarachiRedBus';

    // Guard: credentials must be configured
    if (empty($smtpUser) || empty($smtpPass)
        || str_contains($smtpUser, 'your_gmail')
        || str_contains($smtpPass, 'your_16_char')
        || $smtpPass === 'xxxx xxxx xxxx xxxx'
    ) {
        $err = 'SMTP credentials not configured. Open .env and set SMTP_USERNAME and SMTP_PASSWORD (Google App Password).';
        mailLog("ERROR: $err | To: $toEmail");
        return $err;
    }

    $mail = new PHPMailer(true);

    try {
        // ── SMTP ──────────────────────────────────────────────
        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $smtpPort;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 30;

        // Never log SMTP protocol traffic because AUTH exchanges can expose credentials.
        $mail->SMTPDebug  = SMTP::DEBUG_OFF;

        // Disable SSL peer verification for XAMPP localhost
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ];

        // ── From / To ─────────────────────────────────────────
        $mail->setFrom($smtpUser, $fromName);
        $mail->addAddress($toEmail, $driverName);

        // ── Content ───────────────────────────────────────────
        $mail->Subject = 'KarachiRedBus Driver Verification OTP';

        $mail->AltBody =
            "Hello,\n\n" .
            "Your OTP for KarachiRedBus Driver Portal is:\n\n" .
            "  $otp\n\n" .
            "This OTP will expire in 5 minutes.\n\n" .
            "If you did not request this OTP, please ignore this email.";

        $mail->isHTML(true);
        $portalUrl = defined('APP_URL') ? APP_URL : '';
        $mail->Body = "
<div style='font-family:Segoe UI,Arial,sans-serif;max-width:500px;margin:0 auto;background:#0f0f0f;border-radius:16px;overflow:hidden;border:1px solid #222'>
  <div style='background:linear-gradient(135deg,#EF4444,#FF6B3D);padding:28px 32px;text-align:center'>
    <div style='font-size:2.2rem'>🚌</div>
    <h2 style='color:#fff;margin:8px 0 0;font-size:1.4rem;font-weight:800'>KarachiRedBus</h2>
    <p style='color:rgba(255,255,255,.8);margin:4px 0 0;font-size:.85rem'>Driver Portal Verification</p>
  </div>
  <div style='padding:32px'>
    <p style='color:#e5e7eb;margin:0 0 6px;font-size:.95rem'>Hello,</p>
    <p style='color:#9ca3af;font-size:.9rem;margin:0 0 24px'>Your OTP for KarachiRedBus Driver Portal is:</p>
    <div style='background:#1a1a1a;border:2px dashed #EF4444;border-radius:12px;padding:22px;text-align:center;margin-bottom:24px'>
      <div style='font-size:2.8rem;font-weight:900;letter-spacing:14px;color:#EF4444;font-family:monospace'>$otp</div>
      <div style='color:#6b7280;font-size:.78rem;margin-top:10px'>⏱ Expires in <strong style=\"color:#d97706\">5 minutes</strong></div>
    </div>
    <p style='color:#6b7280;font-size:.82rem;margin:0 0 16px'>Open the Driver Portal and enter this OTP to continue:</p>
    <a href='{$portalUrl}/driver/'
       style='display:block;background:linear-gradient(135deg,#EF4444,#FF6B3D);color:#fff;text-decoration:none;
              padding:13px;border-radius:10px;text-align:center;font-weight:700;font-size:.9rem'>
      Open Driver Portal →
    </a>
    <p style='color:#4b5563;font-size:.75rem;margin:20px 0 0;text-align:center'>
      If you did not request this OTP, please ignore this email.
    </p>
  </div>
</div>";

        $mail->send();

        mailLog("SUCCESS: OTP sent to $toEmail");
        return true;

    } catch (Exception $e) {
        $errInfo = $mail->ErrorInfo;
        mailLog("FAILED: OTP to $toEmail | Error: $errInfo");
        return $errInfo;
    }
}

/**
 * Send driver invitation email with a "Start Tracking" button.
 *
 * @return true|string  true on success, error string on failure
 */
function sendInvitationEmail(
    string $toEmail,
    string $driverName,
    string $busNumber,
    string $routeName,
    string $inviteUrl,
    string $assignedAt = ''
): true|string {

    $smtpHost = getenv('SMTP_HOST')     ?: 'smtp.gmail.com';
    $smtpPort = (int)(getenv('SMTP_PORT') ?: 587);
    $smtpUser = getenv('SMTP_USERNAME') ?: '';
    $smtpPass = getenv('SMTP_PASSWORD') ?: '';
    $fromName = getenv('SMTP_FROM_NAME') ?: 'KarachiRedBus';

    if (empty($smtpUser) || empty($smtpPass)
        || str_contains($smtpUser, 'your_gmail')
        || str_contains($smtpPass, 'your_16_char')
        || $smtpPass === 'xxxx xxxx xxxx xxxx'
    ) {
        $err = 'SMTP credentials not configured in .env';
        mailLog("ERROR: $err | To: $toEmail");
        return $err;
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $smtpPort;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 30;
        $mail->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];

        $mail->SMTPDebug  = SMTP::DEBUG_OFF;

        $mail->setFrom($smtpUser, $fromName);
        $mail->addAddress($toEmail, $driverName);
        $mail->Subject = 'KarachiRedBus — Your Driving Assignment';

        $mail->AltBody =
            "Hello $driverName,\n\n" .
            "You have been assigned to Bus $busNumber on route $routeName.\n" .
            ($assignedAt ? "Assignment time: $assignedAt\n\n" : "\n") .
            "Open this link on your phone to start tracking:\n$inviteUrl\n\n" .
            "This link expires in 24 hours.";

        $assignedRow = $assignedAt
            ? "<div style='display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #2a2a2a'>
                 <span style='color:#6b7280;font-size:.82rem'>Assigned At</span>
                 <span style='color:#e5e7eb;font-weight:600;font-size:.88rem'>$assignedAt</span>
               </div>"
            : '';

        $mail->isHTML(true);
        $mail->Body = "
<div style='font-family:Segoe UI,Arial,sans-serif;max-width:520px;margin:0 auto;background:#0f0f0f;border-radius:16px;overflow:hidden;border:1px solid #222'>
  <div style='background:linear-gradient(135deg,#EF4444,#FF6B3D);padding:28px 32px;text-align:center'>
    <div style='font-size:2.4rem'>🚌</div>
    <h2 style='color:#fff;margin:8px 0 0;font-size:1.4rem;font-weight:800'>KarachiRedBus</h2>
    <p style='color:rgba(255,255,255,.8);margin:4px 0 0;font-size:.85rem'>Driver Assignment</p>
  </div>
  <div style='padding:32px'>
    <p style='color:#e5e7eb;font-size:.95rem;margin:0 0 20px'>Hello <strong>$driverName</strong>,</p>
    <p style='color:#9ca3af;font-size:.88rem;margin:0 0 20px'>You have a new driving assignment. Please open the link below on your phone to start GPS tracking.</p>
    <div style='background:#1a1a1a;border:1px solid #2a2a2a;border-radius:12px;padding:18px;margin-bottom:24px'>
      <div style='display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #2a2a2a'>
        <span style='color:#6b7280;font-size:.82rem'>Bus Number</span>
        <span style='color:#EF4444;font-weight:700;font-size:.88rem'>$busNumber</span>
      </div>
      <div style='display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #2a2a2a'>
        <span style='color:#6b7280;font-size:.82rem'>Route</span>
        <span style='color:#e5e7eb;font-weight:600;font-size:.88rem'>$routeName</span>
      </div>
      $assignedRow
    </div>
    <a href='$inviteUrl'
       style='display:block;background:linear-gradient(135deg,#EF4444,#FF6B3D);color:#fff;text-decoration:none;
              padding:16px;border-radius:12px;text-align:center;font-weight:800;font-size:1rem;
              letter-spacing:.3px;box-shadow:0 4px 20px rgba(239,68,68,.4)'>
      🚀 Start Tracking
    </a>
    <p style='color:#4b5563;font-size:.75rem;margin:20px 0 0;text-align:center'>This link expires in 24 hours.</p>
  </div>
</div>";

        $mail->send();
        // Invitation URLs contain one-time access tokens; never write them to logs.
        mailLog("SUCCESS: Invitation sent to $toEmail");
        return true;

    } catch (Exception $e) {
        $errInfo = $mail->ErrorInfo;
        mailLog("FAILED: Invitation to $toEmail | Error: $errInfo");
        return $errInfo;
    }
}

function sendSupportEmail(string $toEmail, string $toName, string $subject, string $htmlBody, string $altBody = ''): true|string {
    $smtpHost = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
    $smtpPort = (int)(getenv('SMTP_PORT') ?: 587);
    $smtpUser = getenv('SMTP_USERNAME') ?: '';
    $smtpPass = getenv('SMTP_PASSWORD') ?: '';
    $fromName = getenv('SMTP_FROM_NAME') ?: 'KarachiRedBus';

    if (empty($smtpUser) || empty($smtpPass)
        || str_contains($smtpUser, 'your_gmail')
        || str_contains($smtpPass, 'your_16_char')
        || $smtpPass === 'xxxx xxxx xxxx xxxx'
    ) {
        $err = 'SMTP credentials not configured in .env';
        mailLog("ERROR: $err | To: $toEmail");
        return $err;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUser;
        $mail->Password   = $smtpPass;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $smtpPort;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 30;
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ];

        $mail->SMTPDebug  = SMTP::DEBUG_OFF;

        $mail->setFrom($smtpUser, $fromName);
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->AltBody = $altBody ?: strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody));
        $mail->isHTML(true);
        $mail->Body = $htmlBody;

        $mail->send();
        mailLog("SUCCESS: Support email sent to $toEmail | Subject: $subject");
        return true;
    } catch (Exception $e) {
        $errInfo = $mail->ErrorInfo;
        mailLog("FAILED: Support email to $toEmail | Error: $errInfo");
        return $errInfo;
    }
}

/**
 * Generate a 6-digit OTP and save to driver_accounts with 5-minute expiry.
 *
 * @return string  The generated OTP
 */
function generateAndSaveOtp(PDO $pdo, int $driverId, string $gmail): string {
    $otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + 300); // 5 minutes

    $pdo->prepare("
        INSERT INTO driver_accounts (driver_id, gmail, otp_code, otp_expires, otp_verified)
        VALUES (?, ?, ?, ?, 0)
        ON DUPLICATE KEY UPDATE
            gmail        = VALUES(gmail),
            otp_code     = VALUES(otp_code),
            otp_expires  = VALUES(otp_expires),
            otp_verified = 0,
            otp_attempts = 0
    ")->execute([$driverId, $gmail, $otp, $expires]);

    return $otp;
}
