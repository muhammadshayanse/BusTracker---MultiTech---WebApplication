<?php
$pageTitle = 'Contact Us';
require_once 'includes/header.php';
require_once 'includes/session.php';

$success = $error = '';
$ticketNo = '';
$ticketLookup = null;

$ticketThread = [];
$ticketAttachments = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = trim((string)($_POST['action'] ?? ''));
    if ($action === 'reply_ticket') {
        $ticketNo = trim((string)($_POST['ticket_no'] ?? ''));
        $reply = trim(strip_tags((string)($_POST['reply_message'] ?? '')));
        if (!isLoggedIn()) {
            $error = 'Please log in to reply to your ticket.';
        } elseif ($ticketNo === '' || $reply === '') {
            $error = 'Please provide a valid ticket number and reply message.';
        } else {
            try {
                $userId = (int)$_SESSION['user_id'];
                $userName = trim((string)($_SESSION['user_name'] ?? $_SESSION['name'] ?? ''));
                if ($userName === '') {
                    $userName = 'User';
                }

                $ticketStmt = $pdo->prepare("SELECT id, user_id, ticket_no, status FROM contact_messages WHERE ticket_no = ? LIMIT 1");
                $ticketStmt->execute([$ticketNo]);
                $ticketRow = $ticketStmt->fetch(PDO::FETCH_ASSOC);
                if (!$ticketRow || (int)$ticketRow['user_id'] !== $userId) {
                    $error = 'Unable to find your ticket or you are not authorized to reply to it.';
                } else {
                    saveSupportConversation(
                        $pdo,
                        $ticketNo,
                        'user',
                        $userId,
                        $userName,
                        $reply,
                        true
                    );
                    recordSupportActivity(
                        $pdo,
                        $ticketNo,
                        'user_reply',
                        'User replied to support ticket.',
                        'user',
                        $userId,
                        $userName
                    );
                    $pdo->prepare("UPDATE contact_messages SET status = 'unread', last_updated_at = NOW() WHERE ticket_no = ?")
                        ->execute([$ticketNo]);

                    createNotification(
                        $pdo,
                        null,
                        'New support reply from user',
                        'A user has replied to ticket ' . $ticketNo . '.',
                        'info',
                        'contact_message',
                        'web',
                        'user',
                        '/admin/support.php?ticket=' . urlencode($ticketNo),
                        $ticketNo
                    );

                    $success = 'Your reply has been submitted. Our support team will respond soon.';
                }
            } catch (Throwable $e) {
                error_log('Contact ticket reply error: ' . $e->getMessage());
                $error = 'Unable to submit your reply. Please try again later.';
            }
        }
    } else {
        $name    = trim(strip_tags((string)($_POST['name'] ?? '')));
        $email   = trim(strip_tags((string)($_POST['email'] ?? '')));
        $phone   = trim(strip_tags((string)($_POST['phone'] ?? '')));
        $subject = trim(strip_tags((string)($_POST['subject'] ?? '')));
        $message = trim(strip_tags((string)($_POST['message'] ?? '')));
        $rating  = (int)($_POST['rating'] ?? 5);

        if (!$name || !$email || !$subject || !$message) {
            $error = 'Please fill in all required fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            try {
                $ticketNo = 'MSG-' . date('Ymd') . '-' . str_pad((string)(mt_rand(10000, 99999)), 5, '0', STR_PAD_LEFT);
                $userId = isLoggedIn() ? (int)$_SESSION['user_id'] : null;

                $stmt = $pdo->prepare("INSERT INTO contact_messages (user_id, ticket_no, name, email, subject, message, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'unread', NOW())");
                $stmt->execute([$userId, $ticketNo, $name, $email, $subject, $message]);

                $adminTitle = 'New contact message received';
                $adminMessage = 'A new contact message has been received from ' . $name . ' regarding ' . $subject . '.';
                createNotification($pdo, null, $adminTitle, $adminMessage, 'info', 'contact_message', 'web', 'admin', $_SESSION['admin_id'] ?? null, '/admin/support.php?ticket=' . urlencode($ticketNo), $ticketNo);

                saveSupportConversation(
                    $pdo,
                    $ticketNo,
                    'user',
                    $userId,
                    $name,
                    $message,
                    true
                );
                recordSupportActivity(
                    $pdo,
                    $ticketNo,
                    'ticket_created',
                    'New contact ticket created by user.',
                    'user',
                    $userId,
                    $name
                );

                $success = "Thank you, $name! Your message has been received. Your ticket number is $ticketNo. We will respond shortly.";
            } catch (Throwable $e) {
                error_log('Contact form save error: ' . $e->getMessage());
                $error = 'We could not save your message right now. Please try again later.';
            }
        }
    }
}

$lookupKey = '';
if ($ticketNo !== '') {
    $lookupKey = $ticketNo;
} elseif (isset($_GET['ticket']) && trim((string)$_GET['ticket']) !== '') {
    $lookupKey = trim((string)$_GET['ticket']);
}

if ($lookupKey !== '') {
    try {
        $lookupStmt = $pdo->prepare("SELECT * FROM contact_messages WHERE ticket_no = ? AND (user_id IS NULL OR user_id = ?) ORDER BY created_at DESC LIMIT 1");
        $lookupStmt->execute([$lookupKey, isLoggedIn() ? (int)$_SESSION['user_id'] : 0]);
        $ticketLookup = $lookupStmt->fetch(PDO::FETCH_ASSOC);
        if ($ticketLookup) {
            if ($ticketNo === '') {
                $success = $success ?: 'Ticket ' . $lookupKey . ' found.';
            }
            $ticketThread = getSupportThread($pdo, $ticketLookup['ticket_no'], true);
            $ticketAttachments = getSupportAttachments($pdo, $ticketLookup['ticket_no'], true);
        } else {
            $error = $error ?: 'No message found for that ticket number.';
        }
    } catch (Throwable $e) {
        $error = $error ?: 'Unable to look up that ticket number.';
    }
} elseif (isLoggedIn()) {
    try {
        $lookupStmt = $pdo->prepare("SELECT * FROM contact_messages WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
        $lookupStmt->execute([(int)$_SESSION['user_id']]);
        $ticketLookup = $lookupStmt->fetch(PDO::FETCH_ASSOC);
        if ($ticketLookup) {
            $ticketThread = getSupportThread($pdo, $ticketLookup['ticket_no'], true);
            $ticketAttachments = getSupportAttachments($pdo, $ticketLookup['ticket_no'], true);
        }
    } catch (Throwable $e) {
        error_log('Auto ticket lookup error: ' . $e->getMessage());
    }
}

$userTickets = [];
if (isLoggedIn()) {
    try {
        $ticketStmt = $pdo->prepare("SELECT id, ticket_no, subject, status, created_at, reply FROM contact_messages WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
        $ticketStmt->execute([(int)$_SESSION['user_id']]);
        $userTickets = $ticketStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('User tickets query error: ' . $e->getMessage());
    }
}

require_once 'includes/navbar.php';
?>

<style>
.contact-hero {
    min-height: 320px;
    display: flex; align-items: center;
    background: linear-gradient(135deg, #fff 0%, #FFF5F5 60%, #FFF0F0 100%);
    position: relative; overflow: hidden;
}
.contact-hero::before {
    content: '';
    position: absolute; inset: 0;
    background-image:
        linear-gradient(rgba(239,68,68,0.04) 1px, transparent 1px),
        linear-gradient(90deg, rgba(239,68,68,0.04) 1px, transparent 1px);
    background-size: 40px 40px;
}
.contact-info-item {
    display: flex; align-items: flex-start; gap: 1rem;
    padding: 1.2rem;
    background: #F8FAFC;
    border-radius: 12px;
    border: 1px solid #E5E7EB;
    margin-bottom: 1rem;
    transition: var(--transition);
}
.contact-info-item:hover {
    border-color: rgba(239,68,68,0.25);
    background: #fff;
    box-shadow: 0 4px 16px rgba(239,68,68,0.08);
}
.contact-icon {
    width: 44px; height: 44px; flex-shrink: 0;
    background: rgba(239,68,68,0.1);
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    color: var(--primary); font-size: 1.1rem;
}
.faq-item {
    border: 1px solid #E5E7EB;
    border-radius: 12px;
    margin-bottom: .75rem;
    overflow: hidden;
    transition: var(--transition);
}
.faq-item:hover { border-color: rgba(239,68,68,0.2); }
.faq-question {
    padding: 1rem 1.25rem;
    font-weight: 600; cursor: pointer;
    display: flex; justify-content: space-between; align-items: center;
    background: #fff; user-select: none;
}
.faq-question .faq-icon { color: var(--primary); transition: transform .3s; }
.faq-question.open .faq-icon { transform: rotate(45deg); }
.faq-answer {
    display: none;
    padding: 0 1.25rem 1rem;
    color: var(--text-muted); font-size: .9rem; line-height: 1.7;
    background: #fff;
}
.reveal { opacity: 0; transform: translateY(24px); transition: opacity .6s ease, transform .6s ease; }
.reveal.visible { opacity: 1; transform: translateY(0); }
</style>

<!-- Hero -->
<section class="contact-hero">
    <div class="container position-relative" style="z-index:1;text-align:center">
        <span class="route-badge mb-3 d-inline-block">
            <i class="fas fa-envelope me-1"></i> Get In Touch
        </span>
        <h1 class="hero-title">Contact <span class="highlight">Us</span></h1>
        <p style="color:var(--text-muted);font-size:1.1rem;max-width:500px;margin:0 auto">
            Have a question or feedback? We'd love to hear from you. Our team responds within 24 hours.
        </p>
        <?php if (isLoggedIn() && !empty($userTickets)): ?>
        <div style="margin-top:1.5rem;">
            <a href="#myMessagesSection" class="btn-primary-red" style="display:inline-flex;align-items:center;gap:.6rem;padding:10px 18px;border-radius:999px;font-size:.95rem;text-decoration:none;color:#fff;">
                <i class="fas fa-comments"></i> My Messages
            </a>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- Main Content -->
<section class="py-5">
    <div class="container">
        <div class="row g-5">

            <!-- Contact Form -->
            <div class="col-lg-7 reveal">
                <div class="glass-card" style="border-radius:24px;padding:2.5rem">
                    <h4 style="font-weight:800;margin-bottom:.5rem">Send Us a Message</h4>
                    <p style="color:var(--text-muted);margin-bottom:2rem;font-size:.9rem">Fill out the form and we'll get back to you shortly.</p>

                    <?php if ($success): ?>
                    <div class="alert-custom alert-success mb-4">
                        <i class="fas fa-check-circle fa-lg"></i>
                        <div><?= htmlspecialchars($success) ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($error): ?>
                    <div class="alert-custom alert-danger mb-4">
                        <i class="fas fa-exclamation-circle fa-lg"></i>
                        <div><?= htmlspecialchars($error) ?></div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($userTickets)): ?>
                    <div class="card mb-4" style="border-radius:14px;padding:1rem;background:#f8fafc;border:1px solid #e5e7eb;">
                        <div style="font-size:.8rem;font-weight:700;color:#ef4444;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.75rem">My Messages</div>
                        <div style="display:grid;gap:10px;">
                            <?php foreach ($userTickets as $ticket): ?>
                            <a href="<?= APP_URL ?>/contact.php?ticket=<?= urlencode($ticket['ticket_no']) ?>" class="d-flex justify-content-between align-items-center" style="padding:12px 14px;border-radius:12px;background:#fff;border:1px solid #e5e7eb;text-decoration:none;color:var(--text);">
                                <div>
                                    <div style="font-weight:700;font-size:.92rem;"><?= htmlspecialchars($ticket['ticket_no']) ?></div>
                                    <div style="font-size:.84rem;color:var(--text-muted);"><?= htmlspecialchars($ticket['subject']) ?></div>
                                </div>
                                <div style="text-align:right;">
                                    <div style="font-size:.78rem;color:var(--text-muted);"><?= htmlspecialchars(ucfirst($ticket['status'] ?? 'unread')) ?></div>
                                    <div style="font-size:.78rem;color:var(--success);"><?= date('d M Y', strtotime($ticket['created_at'])) ?></div>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($ticketLookup): ?>
                    <div class="card mb-4" style="background:#fffaf8;border:1px solid rgba(239,68,68,.14);border-radius:14px;padding:1rem">
                        <div style="font-size:.8rem;font-weight:700;color:#EF4444;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.4rem">Ticket Details</div>
                        <div style="font-weight:700;margin-bottom:.25rem">Ticket: <?= htmlspecialchars($ticketLookup['ticket_no'] ?? '') ?></div>
                        <div style="color:var(--text-muted);font-size:.9rem;margin-bottom:.5rem">Status: <?= htmlspecialchars(ucfirst($ticketLookup['status'] ?? 'unread')) ?></div>
                        <div style="font-weight:600;margin-bottom:.25rem">Your Message</div>
                        <div style="background:#fff;border:1px solid #f1d8d8;border-radius:10px;padding:.8rem;color:var(--text-muted);font-size:.92rem;white-space:pre-wrap;"><?= nl2br(htmlspecialchars($ticketLookup['message'] ?? '')) ?></div>
                        <?php if (!empty($ticketLookup['reply'])): ?>
                        <div style="font-weight:600;margin-top:.8rem;margin-bottom:.25rem">Admin Reply</div>
                        <div style="background:#fff;border:1px solid #dbeafe;border-radius:10px;padding:.8rem;color:var(--text-muted);font-size:.92rem;white-space:pre-wrap;"><?= nl2br(htmlspecialchars($ticketLookup['reply'])) ?></div>
                        <?php endif; ?>

                        <?php if (!empty($ticketThread)): ?>
                        <div style="font-weight:600;margin-top:1rem;margin-bottom:.5rem">Conversation History</div>
                        <?php foreach ($ticketThread as $item): ?>
                        <div style="margin-bottom:.85rem;padding:1rem;border-radius:12px;border:1px solid #E5E7EB;background:#FAFAFA;">
                            <div style="font-size:.8rem;color:var(--text-muted);margin-bottom:.35rem">
                                <strong><?= htmlspecialchars(ucfirst($item['sender_type'])) ?></strong>
                                • <?= date('d M Y H:i', strtotime($item['created_at'])) ?>
                                <?php if ($item['sender_type'] === 'admin'): ?>
                                    <span style="color:#16a34a;font-weight:600;margin-left:.5rem">Admin reply</span>
                                <?php endif; ?>
                            </div>
                            <div style="font-size:.92rem;color:var(--text);white-space:pre-wrap;"><?= nl2br(htmlspecialchars($item['message'])) ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>

                        <?php if (!empty($ticketAttachments)): ?>
                        <div style="font-weight:600;margin-top:1rem;margin-bottom:.5rem">Attachments</div>
                        <div style="background:#fff;border:1px solid #E5E7EB;border-radius:12px;padding:1rem;">
                            <?php foreach ($ticketAttachments as $attach): ?>
                            <div style="margin-bottom:.7rem;">
                                <a href="<?= APP_URL . '/uploads/' . ltrim(htmlspecialchars($attach['file_path']), '/') ?>" target="_blank" style="font-size:.9rem;color:var(--primary);text-decoration:none;">
                                    <?= htmlspecialchars($attach['original_name']) ?>
                                </a>
                                <span style="color:var(--text-muted);font-size:.8rem;">(<?= htmlspecialchars($attach['mime_type']) ?>, <?= number_format((int)$attach['file_size']) ?> bytes)</span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($ticketLookup && isLoggedIn()): ?>
                        <div class="card mb-4" style="border-radius:16px;padding:1.25rem;background:#fff;border:1px solid #E5E7EB;">
                            <div style="font-weight:700;margin-bottom:.75rem">Reply to this Ticket</div>
                            <form method="POST" id="ticketReplyForm" novalidate>
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="reply_ticket">
                                <input type="hidden" name="ticket_no" value="<?= htmlspecialchars($ticketLookup['ticket_no']) ?>">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Your Reply</label>
                                    <textarea name="reply_message" class="form-control-dark form-control" rows="4" placeholder="Write your message to support..." required><?= htmlspecialchars($_POST['reply_message'] ?? '') ?></textarea>
                                </div>
                                <button type="submit" class="btn-primary-red" style="justify-content:center;padding:12px 18px;font-size:0.95rem">
                                    <i class="fas fa-reply me-1"></i> Send Reply
                                </button>
                            </form>
                        </div>
                        <?php elseif ($ticketLookup && !isLoggedIn()): ?>
                        <div class="card mb-4" style="border-radius:16px;padding:1rem;background:#fff;border:1px solid #E5E7EB;">
                            <div style="font-weight:700;margin-bottom:.5rem">Login to Reply</div>
                            <div style="color:var(--text-muted);font-size:.92rem;line-height:1.6">
                                Please <a href="<?= APP_URL ?>/login.php">log in</a> to reply to this ticket and receive real-time updates in your notifications.
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <form method="POST" id="contactForm" novalidate>
                        <?= csrfField() ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Full Name <span style="color:var(--primary)">*</span></label>
                                <input type="text" name="name" class="form-control-dark form-control"
                                       placeholder="Muhammad Ali" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
                                <div class="invalid-feedback">Name is required.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Email Address <span style="color:var(--primary)">*</span></label>
                                <input type="email" name="email" class="form-control-dark form-control"
                                       placeholder="you@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                                <div class="invalid-feedback">Valid email required.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Phone Number</label>
                                <input type="tel" name="phone" class="form-control-dark form-control"
                                       placeholder="+92 300 1234567" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Subject <span style="color:var(--primary)">*</span></label>
                                <select name="subject" class="form-control-dark form-select" required>
                                    <option value="">— Select Subject —</option>
                                    <?php
                                    $subjects = ['General Inquiry','Bus Tracking Issue','Booking Problem','Driver Complaint','Route Suggestion','Partnership','Other'];
                                    foreach ($subjects as $s):
                                    ?>
                                    <option value="<?= $s ?>" <?= ($_POST['subject'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Message <span style="color:var(--primary)">*</span></label>
                                <textarea name="message" class="form-control-dark form-control" rows="5"
                                          placeholder="Tell us how we can help you..." required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Rate Your Experience</label>
                                <div class="d-flex gap-2" id="starRating">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <label style="cursor:pointer;font-size:1.6rem;color:#E5E7EB;transition:.2s" class="star-label" data-val="<?= $i ?>">
                                        ★
                                        <input type="radio" name="rating" value="<?= $i ?>" style="display:none" <?= ($i == 5) ? 'checked' : '' ?>>
                                    </label>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn-primary-red w-100" style="justify-content:center;padding:14px;font-size:1rem" id="submitBtn">
                                    <i class="fas fa-paper-plane"></i> Send Message
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Contact Info -->
            <div class="col-lg-5">
                <div class="reveal">
                    <h4 style="font-weight:800;margin-bottom:1.5rem">Contact Information</h4>

                    <div class="contact-info-item">
                        <div class="contact-icon"><i class="fas fa-map-marker-alt"></i></div>
                        <div>
                            <div style="font-weight:700;margin-bottom:3px">Office Address</div>
                            <div style="color:var(--text-muted);font-size:.9rem">Saima Tower, Aptech IIC<br>Karachi, Sindh 74200, Pakistan</div>
                        </div>
                    </div>

                    <div class="contact-info-item">
                        <div class="contact-icon"><i class="fas fa-phone-alt"></i></div>
                        <div>
                            <div style="font-weight:700;margin-bottom:3px">Phone Numbers</div>
                            <div style="color:var(--text-muted);font-size:.9rem">
                                03127992724 (Main)<br>
                                03368081179 (WhatsApp)
                            </div>
                        </div>
                    </div>

                    <div class="contact-info-item">
                        <div class="contact-icon"><i class="fas fa-envelope"></i></div>
                        <div>
                            <div style="font-weight:700;margin-bottom:3px">Email Addresses</div>
                            <div style="color:var(--text-muted);font-size:.9rem">
                                raja.wasiq109@gmail.com
                            </div>
                        </div>
                    </div>

                    <div class="contact-info-item">
                        <div class="contact-icon"><i class="fas fa-clock"></i></div>
                        <div>
                            <div style="font-weight:700;margin-bottom:3px">Working Hours</div>
                            <div style="color:var(--text-muted);font-size:.9rem">
                                Mon – Fri: 8:00 AM – 8:00 PM<br>
                                Sat – Sun: 9:00 AM – 5:00 PM<br>
                                <span style="color:var(--success);font-weight:600">Bus Service: 24/7</span>
                            </div>
                        </div>
                    </div>

                    <!-- Social -->
                    <div style="margin-top:1.5rem">
                        <div style="font-weight:700;margin-bottom:.75rem">Follow Us</div>
                        <div class="d-flex gap-2">
                            <?php
                            $socials = [
                                ['fab fa-facebook-f','#1877F2'],
                                ['fab fa-twitter','#1DA1F2'],
                                ['fab fa-instagram','#E4405F'],
                                ['fab fa-whatsapp','#25D366'],
                                ['fab fa-youtube','#FF0000'],
                            ];
                            foreach ($socials as [$icon, $color]):
                            ?>
                            <a href="#" style="width:40px;height:40px;border-radius:10px;background:#F8FAFC;border:1px solid #E5E7EB;display:flex;align-items:center;justify-content:center;color:var(--text-muted);text-decoration:none;transition:.25s"
                               onmouseover="this.style.background='<?= $color ?>';this.style.color='#fff';this.style.borderColor='<?= $color ?>'"
                               onmouseout="this.style.background='#F8FAFC';this.style.color='var(--text-muted)';this.style.borderColor='#E5E7EB'">
                                <i class="<?= $icon ?>"></i>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Google Map -->
<section class="py-0 reveal">
    <div style="border-top:1px solid #E5E7EB;border-bottom:1px solid #E5E7EB">
        <iframe
            src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3619.8!2d67.0011!3d24.8607!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x3eb33e06651d4bbf%3A0x9cf92f44555a0c23!2sM.A.%20Jinnah%20Road%2C%20Karachi!5e0!3m2!1sen!2spk!4v1"
            width="100%" height="400" style="border:0;display:block" allowfullscreen loading="lazy"
            referrerpolicy="no-referrer-when-downgrade">
        </iframe>
    </div>
</section>

<!-- FAQ -->
<section class="py-5" style="background:#F8FAFC">
    <div class="container">
        <div class="text-center mb-5 reveal">
            <span class="route-badge mb-3 d-inline-block">FAQ</span>
            <h2 class="section-title">Frequently Asked <span>Questions</span></h2>
            <div class="section-divider mx-auto"></div>
        </div>
        <div class="row justify-content-center">
            <div class="col-lg-8 reveal">
                <?php
                $faqs = [
                    ['How do I track my bus?',
                     'Go to the Live Tracking page, enter your bus number (e.g. KRB-001) or select your route. The map will show the real-time location of your bus.'],
                    ['How do I book a ticket online?',
                     'Click "Book Ticket" in the navigation, select your route, date, and seat. Pay via Cash, Card, JazzCash, or EasyPaisa and receive a QR-code ticket instantly.'],
                    ['Can I cancel my booking?',
                     'Yes, you can cancel up to 2 hours before departure from your Profile page. Refunds are processed within 3-5 business days.'],
                    ['What payment methods are accepted?',
                     'We accept Cash, Credit/Debit Card, JazzCash, and EasyPaisa. All online payments are secured with SSL encryption.'],
                    ['How accurate is the GPS tracking?',
                     'Our GPS tracking has 99% accuracy with updates every 3 seconds. ETA predictions account for real-time traffic conditions.'],
                    ['How do I report a driver issue?',
                     'Use the Contact form above, select "Driver Complaint" as the subject, and provide the bus number and driver details. We investigate all complaints within 24 hours.'],
                ];
                foreach ($faqs as $i => [$q, $a]):
                ?>
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span><?= $q ?></span>
                        <i class="fas fa-plus faq-icon"></i>
                    </div>
                    <div class="faq-answer"><?= $a ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>

<script>
// FAQ toggle
function toggleFaq(el) {
    const answer = el.nextElementSibling;
    const isOpen = el.classList.contains('open');
    document.querySelectorAll('.faq-question.open').forEach(q => {
        q.classList.remove('open');
        q.nextElementSibling.style.display = 'none';
    });
    if (!isOpen) {
        el.classList.add('open');
        answer.style.display = 'block';
    }
}

// Star rating
document.querySelectorAll('.star-label').forEach((star, idx, stars) => {
    star.addEventListener('mouseover', () => {
        stars.forEach((s, i) => s.style.color = i <= idx ? '#EF4444' : '#E5E7EB');
    });
    star.addEventListener('mouseout', () => {
        const checked = document.querySelector('input[name="rating"]:checked');
        const val = checked ? parseInt(checked.value) - 1 : 4;
        stars.forEach((s, i) => s.style.color = i <= val ? '#EF4444' : '#E5E7EB');
    });
    star.addEventListener('click', () => {
        star.querySelector('input').checked = true;
        stars.forEach((s, i) => s.style.color = i <= idx ? '#EF4444' : '#E5E7EB');
    });
});
// Init stars
document.querySelectorAll('.star-label').forEach((s, i) => s.style.color = i < 5 ? '#EF4444' : '#E5E7EB');

// Form validation
document.getElementById('contactForm').addEventListener('submit', function(e) {
    let valid = true;
    this.querySelectorAll('[required]').forEach(field => {
        if (!field.value.trim()) { field.classList.add('is-invalid'); valid = false; }
        else field.classList.remove('is-invalid');
    });
    if (!valid) e.preventDefault();
    else {
        const btn = document.getElementById('submitBtn');
        btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Sending...';
        btn.disabled = true;
    }
});

<?php if ($success && $ticketNo): ?>
window.addEventListener('load', function () {
    window.alert('Message received successfully. Your ticket number is <?= htmlspecialchars($ticketNo, ENT_QUOTES, 'UTF-8') ?>');
});
<?php endif; ?>

// Scroll reveal
const obs = new IntersectionObserver(entries => {
    entries.forEach((e, i) => {
        if (e.isIntersecting) { setTimeout(() => e.target.classList.add('visible'), i * 80); obs.unobserve(e.target); }
    });
}, { threshold: 0.1 });
document.querySelectorAll('.reveal').forEach(el => obs.observe(el));
</script>
