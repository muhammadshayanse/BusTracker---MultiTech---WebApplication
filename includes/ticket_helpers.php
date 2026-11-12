<?php
/**
 * includes/ticket_helpers.php
 * Shared functions for rendering the ticket card, action buttons, and JS.
 * Included by both booking.php (step 5) and ticket.php.
 */
if (!function_exists('renderTicketCard')):

function renderTicketCard(array $t, bool $isCancelled, string $statusCls): string
{
    $cancelledWatermark = $isCancelled
        ? '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;
                       pointer-events:none;z-index:10;transform:rotate(-25deg)">
               <span style="font-size:3.8rem;font-weight:900;color:rgba(239,68,68,.18);
                            letter-spacing:6px;text-transform:uppercase;white-space:nowrap;
                            border:6px solid rgba(239,68,68,.18);padding:6px 18px;border-radius:8px">
                   CANCELLED
               </span>
           </div>'
        : '';

    $acBadge = !empty($t['ac'])
        ? '<span style="background:rgba(37,99,235,.1);color:#2563eb;border-radius:6px;
                        padding:2px 8px;font-size:.72rem;font-weight:600;margin-left:4px">
               <i class="fas fa-snowflake me-1"></i>AC
           </span>'
        : '';

    ob_start(); ?>
    <div class="ticket-card" id="ticketCard" style="position:relative;overflow:hidden">
        <?= $cancelledWatermark ?>

        <div class="ticket-header">
            <div style="font-size:1.5rem;font-weight:800">
                <i class="fas fa-bus me-2"></i>KarachiRedBus
            </div>
            <div style="font-size:.9rem;opacity:.8;margin-top:5px">
                E-Ticket &nbsp;&middot;&nbsp; <?= htmlspecialchars($t['route_name'] ?? '') ?>
            </div>
        </div>

        <div class="ticket-body">
            <!-- Ref + Status -->
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Booking Ref</div>
                    <div style="font-weight:800;color:var(--primary);font-size:1.05rem"><?= htmlspecialchars($t['booking_ref']) ?></div>
                </div>
                <div class="text-end">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Status</div>
                    <span class="<?= $statusCls ?>" style="font-size:.82rem"><?= ucfirst($t['status']) ?></span>
                </div>
            </div>

            <div class="ticket-divider">
                <div class="ticket-circle"></div>
                <div class="ticket-circle" style="margin-left:auto"></div>
            </div>

            <!-- Route -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">From</div>
                    <div style="font-weight:800;font-size:1.1rem"><?= htmlspecialchars($t['from_name']) ?></div>
                </div>
                <div style="color:var(--primary);font-size:1.3rem"><i class="fas fa-arrow-right"></i></div>
                <div class="text-end">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">To</div>
                    <div style="font-weight:800;font-size:1.1rem"><?= htmlspecialchars($t['to_name']) ?></div>
                </div>
            </div>

            <!-- Details grid -->
            <div class="row g-3 mb-3">
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Passenger</div>
                    <div style="font-weight:700"><?= htmlspecialchars($t['passenger_name']) ?></div>
                </div>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Seat</div>
                    <div style="font-weight:700;color:var(--primary);font-size:1.1rem"><?= htmlspecialchars($t['seat_number']) ?></div>
                </div>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Route</div>
                    <div style="font-weight:600"><?= htmlspecialchars($t['route_name'] ?? ($t['from_name'] . ' → ' . $t['to_name'])) ?></div>
                </div>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Travel Date</div>
                    <div style="font-weight:600"><?= date('d M Y', strtotime($t['journey_date'])) ?></div>
                </div>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Departure</div>
                    <div style="font-weight:600"><?= date('h:i A', strtotime($t['departure_time'])) ?></div>
                </div>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Booking Time</div>
                    <div style="font-weight:600;font-size:.85rem"><?= date('d M Y, h:i A', strtotime($t['booking_time'] ?? $t['booked_at'] ?? 'now')) ?></div>
                </div>
                <?php if (!empty($t['arrival_time'])): ?>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Expected Arrival</div>
                    <div style="font-weight:600"><?= date('h:i A', strtotime($t['arrival_time'])) ?></div>
                </div>
                <?php endif; ?>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Booking ID</div>
                    <div style="font-weight:600;font-size:.85rem"><?= htmlspecialchars($t['booking_ref'] ?? '') ?></div>
                </div>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Bus</div>
                    <div style="font-weight:600;display:flex;align-items:center">
                        <?= htmlspecialchars($t['bus_number'] ?? 'TBA') ?><?= $acBadge ?>
                    </div>
                </div>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Payment</div>
                    <div style="font-weight:600"><?= ucfirst($t['payment_method'] ?? 'N/A') ?></div>
                </div>
                <div class="col-6">
                    <div style="color:var(--text-muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.5px">Fare</div>
                    <div style="font-weight:800;color:var(--primary);font-size:1.1rem">&#8360;<?= number_format((float)$t['fare']) ?></div>
                </div>
            </div>

            <!-- QR code -->
            <div class="text-center mt-3 pt-3" style="border-top:1px dashed var(--glass-border)">
                <div id="ticketQR" style="display:inline-block;padding:10px;background:#fff;border-radius:10px;margin-bottom:8px"></div>
                <div style="font-size:.72rem;color:var(--text-muted)">
                    Scan at boarding &middot; <?= htmlspecialchars($t['booking_ref']) ?>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

endif;

/* ─────────────────────────────────────────────────────── */

if (!function_exists('renderTicketActions')):

function renderTicketActions(int $bookingId, string $ref, bool $showBack = true, string $status = ''): string
{
    $safeRef  = htmlspecialchars($ref, ENT_QUOTES);
    $backBtn  = $showBack
        ? '<a href="profile.php" class="tkt-btn tkt-btn-back"><i class="fas fa-list"></i><span>My Bookings</span></a>'
        : '';
    $trackBtn = ($status === 'confirmed')
        ? '<a href="' . APP_URL . '/track.php?booking_id=' . $bookingId . '" class="tkt-btn tkt-btn-track"><i class="fas fa-map-marker-alt"></i><span>🚌 Track My Bus</span></a>'
        : '';
    return <<<HTML
<div class="tkt-actions" id="ticketActions">
    <button class="tkt-btn tkt-btn-img"   onclick="saveAsImage()"  id="btnSaveImg">
        <i class="fas fa-image"></i><span>Save as Image</span>
    </button>
    <button class="tkt-btn tkt-btn-pdf"   onclick="downloadPDF()"  id="btnPDF">
        <i class="fas fa-file-pdf"></i><span>Download PDF</span>
    </button>
    <button class="tkt-btn tkt-btn-print" onclick="printTicket()">
        <i class="fas fa-print"></i><span>Print</span>
    </button>
    <button class="tkt-btn tkt-btn-share" onclick="shareTicket('{$safeRef}')">
        <i class="fas fa-share-alt"></i><span>Share</span>
    </button>
    {$trackBtn}
    {$backBtn}
</div>
HTML;
}

endif;

/* ─────────────────────────────────────────────────────── */

if (!function_exists('ticketScripts')):

function ticketScripts(array $t): string
{
    $ref    = htmlspecialchars($t['booking_ref'], ENT_QUOTES);
    $appUrl = APP_URL;
    return <<<HTML
<!-- QR Code -->
<script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
<!-- html2canvas -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<!-- jsPDF -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

<style>
/* ── Ticket action bar ── */
.tkt-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 20px;
    justify-content: center;
}
.tkt-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 10px 18px;
    border-radius: 10px;
    font-size: .84rem;
    font-weight: 700;
    cursor: pointer;
    border: none;
    font-family: inherit;
    text-decoration: none;
    transition: transform .15s, box-shadow .2s, opacity .2s;
    white-space: nowrap;
}
.tkt-btn:hover  { transform: translateY(-2px); }
.tkt-btn:active { transform: translateY(0); }
.tkt-btn:disabled { opacity: .55; cursor: not-allowed; transform: none !important; }

.tkt-btn-img   { background:linear-gradient(135deg,#7C3AED,#A855F7); color:#fff; box-shadow:0 4px 14px rgba(124,58,237,.3); }
.tkt-btn-img:hover   { box-shadow:0 6px 20px rgba(124,58,237,.45); }
.tkt-btn-pdf   { background:linear-gradient(135deg,#DC2626,#EF4444); color:#fff; box-shadow:0 4px 14px rgba(220,38,38,.3); }
.tkt-btn-pdf:hover   { box-shadow:0 6px 20px rgba(220,38,38,.45); }
.tkt-btn-print { background:linear-gradient(135deg,#0369A1,#0EA5E9); color:#fff; box-shadow:0 4px 14px rgba(3,105,161,.3); }
.tkt-btn-print:hover { box-shadow:0 6px 20px rgba(3,105,161,.45); }
.tkt-btn-share { background:linear-gradient(135deg,#059669,#10B981); color:#fff; box-shadow:0 4px 14px rgba(5,150,105,.3); }
.tkt-btn-share:hover { box-shadow:0 6px 20px rgba(5,150,105,.45); }
.tkt-btn-back  { background:transparent; border:1.5px solid var(--glass-border,#E5E7EB);
                 color:var(--text-muted,#6B7280); }
.tkt-btn-back:hover { border-color:#9CA3AF; color:var(--text,#111827); }
.tkt-btn-track { background:linear-gradient(135deg,#b91c1c,#ef4444); color:#fff; box-shadow:0 4px 14px rgba(185,28,28,.35); }
.tkt-btn-track:hover { box-shadow:0 6px 20px rgba(185,28,28,.5); }

/* ── Profile booking action buttons ── */
.bk-action-btn {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 10px;
    border-radius: 7px;
    font-size: .75rem;
    font-weight: 600;
    cursor: pointer;
    border: none;
    font-family: inherit;
    text-decoration: none;
    transition: transform .15s, box-shadow .15s, opacity .2s;
    white-space: nowrap;
}
.bk-action-btn:hover  { transform: translateY(-1px); }
.bk-action-btn:disabled { opacity:.5; cursor:not-allowed; transform:none !important; }
.bk-btn-view  { background:rgba(37,99,235,.1);  color:#2563eb; border:1px solid rgba(37,99,235,.2); }
.bk-btn-view:hover  { background:rgba(37,99,235,.18); }
.bk-btn-img   { background:rgba(124,58,237,.1); color:#7C3AED; border:1px solid rgba(124,58,237,.2); }
.bk-btn-img:hover   { background:rgba(124,58,237,.18); }
.bk-btn-pdf   { background:rgba(220,38,38,.1);  color:#DC2626; border:1px solid rgba(220,38,38,.2); }
.bk-btn-pdf:hover   { background:rgba(220,38,38,.18); }
.bk-btn-print { background:rgba(3,105,161,.1);  color:#0369A1; border:1px solid rgba(3,105,161,.2); }
.bk-btn-print:hover { background:rgba(3,105,161,.18); }

/* ── Print styles ── */
@media print {
    #ticketActions, #mainNav, #siteHeader, .footer-main,
    #particles-bg, .trk-header, .container > *:not(#printTarget) { display:none !important; }
    .ticket-card { box-shadow:none !important; border:1px solid #ddd !important; }
    body { background:#fff !important; }
}
</style>

<script>
(function () {
    /* ── Generate QR ── */
    if (typeof QRCode !== 'undefined' && document.getElementById('ticketQR')) {
        QRCode.toCanvas(
            document.createElement('canvas'),
            '{$ref}',
            { width: 110, margin: 1, color: { dark: '#111827', light: '#ffffff' } },
            function (err, canvas) {
                if (!err) document.getElementById('ticketQR').appendChild(canvas);
            }
        );
    }

    /* ── Shared capture ── */
    function captureTicket(scale) {
        scale = scale || 3;
        var card    = document.getElementById('ticketCard');
        var actions = document.getElementById('ticketActions');
        if (actions) actions.style.display = 'none';

        return html2canvas(card, {
            scale: scale,
            useCORS: true,
            allowTaint: true,
            backgroundColor: '#ffffff',
            logging: false,
            onclone: function (doc) {
                /* Force white background in clone so PNG is not transparent */
                var el = doc.getElementById('ticketCard');
                if (el) el.style.background = '#ffffff';
            }
        }).then(function (canvas) {
            if (actions) actions.style.display = '';
            return canvas;
        }).catch(function (e) {
            if (actions) actions.style.display = '';
            throw e;
        });
    }

    /* ── Save as Image ── */
    window.saveAsImage = function () {
        var btn = document.getElementById('btnSaveImg');
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Saving\u2026</span>'; }

        captureTicket(3).then(function (canvas) {
            var link = document.createElement('a');
            link.download = 'KRB-Ticket-{$ref}.png';
            link.href = canvas.toDataURL('image/png', 1.0);
            link.click();
        }).catch(function () {
            alert('Could not capture ticket. Please use Print instead.');
        }).finally(function () {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-image"></i><span>Save as Image</span>'; }
        });
    };

    /* ── Download PDF ── */
    window.downloadPDF = function () {
        var btn = document.getElementById('btnPDF');
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Generating\u2026</span>'; }

        captureTicket(3).then(function (canvas) {
            var imgData = canvas.toDataURL('image/png', 1.0);
            var jsPDF   = window.jspdf.jsPDF;
            var pdf     = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
            var pdfW    = pdf.internal.pageSize.getWidth();
            var pdfH    = pdf.internal.pageSize.getHeight();
            var drawW   = pdfW - 20;
            var drawH   = drawW * (canvas.height / canvas.width);
            var yOff    = drawH < pdfH ? (pdfH - drawH) / 2 : 10;
            pdf.addImage(imgData, 'PNG', 10, yOff, drawW, drawH);
            pdf.save('KRB-Ticket-{$ref}.pdf');
        }).catch(function () {
            alert('Could not generate PDF. Please use Print instead.');
        }).finally(function () {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-file-pdf"></i><span>Download PDF</span>'; }
        });
    };

    /* ── Print ── */
    window.printTicket = function () {
        var card = document.getElementById('ticketCard');
        if (!card) return;
        var win = window.open('', '_blank', 'width=540,height=720');
        win.document.write(
            '<!DOCTYPE html><html><head>' +
            '<meta charset="UTF-8"><title>KRB Ticket - {$ref}</title>' +
            '<link rel="stylesheet" href="{$appUrl}/assets/css/style.css">' +
            '<style>body{background:#fff;display:flex;justify-content:center;padding:20px;font-family:Inter,sans-serif}' +
            '.ticket-card{max-width:460px;width:100%}</style>' +
            '</head><body>' + card.outerHTML +
            '<script>window.onload=function(){window.print();window.close()}<\/script>' +
            '</body></html>'
        );
        win.document.close();
    };

    /* ── Share ── */
    window.shareTicket = function (ref) {
        var url  = '{$appUrl}/ticket.php?ref=' + encodeURIComponent(ref);
        var text = 'My KarachiRedBus ticket: ' + ref;
        if (navigator.share) {
            navigator.share({ title: 'KRB Ticket', text: text, url: url }).catch(function(){});
        } else {
            navigator.clipboard.writeText(url).then(function () {
                alert('Ticket link copied to clipboard!');
            }).catch(function () {
                prompt('Copy this link:', url);
            });
        }
    };

    /* ── Per-booking quick actions (profile page) ── */
    window.quickSaveImage = function (bookingId) {
        openTicketModal(bookingId, function () { saveAsImage(); });
    };
    window.quickDownloadPDF = function (bookingId) {
        openTicketModal(bookingId, function () { downloadPDF(); });
    };
    window.quickPrint = function (bookingId) {
        openTicketModal(bookingId, function () { printTicket(); });
    };

    /* Opens a hidden modal with the ticket rendered, runs callback, then removes it */
    function openTicketModal(bookingId, callback) {
        fetch('{$appUrl}/api/get_ticket.php?id=' + bookingId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) { alert(data.message || 'Could not load ticket.'); return; }
                /* Build a temporary off-screen ticket card */
                var wrap = document.createElement('div');
                wrap.id  = 'ticketCard';
                wrap.className = 'ticket-card';
                wrap.style.cssText = 'position:fixed;left:-9999px;top:0;width:460px;background:#fff;z-index:-1';
                wrap.innerHTML = buildTicketHTML(data.ticket);
                document.body.appendChild(wrap);

                /* Wait a tick for fonts/layout, then run action */
                setTimeout(function () {
                    callback();
                    /* Remove after a short delay to allow async capture */
                    setTimeout(function () {
                        if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
                    }, 4000);
                }, 200);
            })
            .catch(function () { alert('Network error. Please try again.'); });
    }

    function buildTicketHTML(t) {
        var cancelled = t.status === 'cancelled'
            ? '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none;z-index:10;transform:rotate(-25deg)">' +
              '<span style="font-size:3.8rem;font-weight:900;color:rgba(239,68,68,.18);letter-spacing:6px;text-transform:uppercase;white-space:nowrap;border:6px solid rgba(239,68,68,.18);padding:6px 18px;border-radius:8px">CANCELLED</span></div>'
            : '';
        var statusColor = { confirmed:'#16a34a', pending:'#d97706', cancelled:'#dc2626', completed:'#2563eb' }[t.status] || '#6b7280';
        return cancelled +
            '<div class="ticket-header"><div style="font-size:1.3rem;font-weight:800"><i class="fas fa-bus" style="margin-right:8px"></i>KarachiRedBus</div>' +
            '<div style="font-size:.85rem;opacity:.8;margin-top:4px">E-Ticket &middot; ' + (t.route_name||'') + '</div></div>' +
            '<div class="ticket-body">' +
            '<div style="display:flex;justify-content:space-between;margin-bottom:12px">' +
            '<div><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase;letter-spacing:.5px">Booking Ref</div>' +
            '<div style="font-weight:800;color:#EF4444;font-size:1rem">' + t.booking_ref + '</div></div>' +
            '<div style="text-align:right"><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase;letter-spacing:.5px">Status</div>' +
            '<div style="font-weight:700;color:' + statusColor + '">' + t.status.charAt(0).toUpperCase()+t.status.slice(1) + '</div></div></div>' +
            '<div style="border-top:1px dashed #E5E7EB;margin:10px 0"></div>' +
            '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">' +
            '<div><div style="color:#9CA3AF;font-size:.7rem">FROM</div><div style="font-weight:800;font-size:1rem">' + t.from_name + '</div></div>' +
            '<div style="color:#EF4444;font-size:1.2rem">\u2192</div>' +
            '<div style="text-align:right"><div style="color:#9CA3AF;font-size:.7rem">TO</div><div style="font-weight:800;font-size:1rem">' + t.to_name + '</div></div></div>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px">' +
            '<div><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase">Passenger</div><div style="font-weight:700">' + t.passenger_name + '</div></div>' +
            '<div><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase">Seat</div><div style="font-weight:700;color:#EF4444;font-size:1.05rem">' + t.seat_number + '</div></div>' +
            '<div><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase">Date</div><div style="font-weight:600">' + formatDate(t.journey_date) + '</div></div>' +
            '<div><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase">Departure</div><div style="font-weight:600">' + formatTime(t.departure_time) + '</div></div>' +
            (t.arrival_time ? '<div><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase">Expected Arrival</div><div style="font-weight:600">' + formatTime(t.arrival_time) + '</div></div>' : '') +
            '<div><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase">Bus</div><div style="font-weight:600">' + (t.bus_number||'TBA') + '</div></div>' +
            '<div><div style="color:#9CA3AF;font-size:.7rem;text-transform:uppercase">Fare</div><div style="font-weight:800;color:#EF4444">\u20a8' + Number(t.fare).toLocaleString() + '</div></div>' +
            '</div></div>';
    }

    function formatDate(d) {
        if (!d) return '';
        var p = d.split('-');
        var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        return p[2] + ' ' + months[parseInt(p[1],10)-1] + ' ' + p[0];
    }
    function formatTime(t) {
        if (!t) return '';
        var p = t.split(':');
        var h = parseInt(p[0],10);
        var m = p[1];
        var ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        return h + ':' + m + ' ' + ampm;
    }
})();
</script>
HTML;
}

endif;
