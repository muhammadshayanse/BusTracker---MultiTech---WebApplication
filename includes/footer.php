<footer class="footer-main">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="footer-brand mb-3"><i class="fas fa-bus me-2"></i>KarachiRedBus</div>
                <p style="color:var(--text-muted);font-size:.9rem;line-height:1.7;">
                    Karachi's premium smart city transport system. Safe, reliable, and comfortable bus services across the city.
                </p>
                <div class="mt-3">
                    <a href="#" class="social-icon"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-twitter"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-instagram"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-whatsapp"></i></a>
                </div>
            </div>
            <div class="col-lg-2 col-6">
                <h6 style="color:var(--text);font-weight:700;margin-bottom:1rem;">Quick Links</h6>
                <a href="<?= APP_URL ?>/index.php" class="footer-link">Home</a>
                <a href="<?= APP_URL ?>/routes.php" class="footer-link">Routes</a>
                <a href="<?= APP_URL ?>/booking.php" class="footer-link">Book Ticket</a>
                <a href="<?= APP_URL ?>/tracking.php" class="footer-link">Live Tracking</a>
                <a href="<?= APP_URL ?>/about.php" class="footer-link">About Us</a>
            </div>
            <div class="col-lg-2 col-6">
                <h6 style="color:var(--text);font-weight:700;margin-bottom:1rem;">Services</h6>
                <a href="#" class="footer-link">City Routes</a>
                <a href="#" class="footer-link">Express Service</a>
                <a href="#" class="footer-link">Night Service</a>
                <a href="#" class="footer-link">Charter Bus</a>
                <a href="#" class="footer-link">School Bus</a>
            </div>
            <div class="col-lg-4">
                <h6 style="color:var(--text);font-weight:700;margin-bottom:1rem;">Contact Info</h6>
                <p style="color:var(--text-muted);font-size:.9rem;">
                    <i class="fas fa-map-marker-alt me-2" style="color:var(--primary)"></i>
                    Saima Tower, Aptech IIC, Karachi, Sindh 74200, Pakistan
                </p>
                <p style="color:var(--text-muted);font-size:.9rem;">
                    <i class="fas fa-phone me-2" style="color:var(--primary)"></i>
                    03127992724 (Main)
                </p>
                <p style="color:var(--text-muted);font-size:.9rem;">
                    <i class="fas fa-phone me-2" style="color:var(--primary)"></i>
                    03368081179 (WhatsApp)
                </p>
                <p style="color:var(--text-muted);font-size:.9rem;">
                    <i class="fas fa-envelope me-2" style="color:var(--primary)"></i>
                    raja.wasiq109@gmail.com
                </p>
                <p style="color:var(--text-muted);font-size:.9rem;">
                    <i class="fas fa-clock me-2" style="color:var(--primary)"></i>
                    24/7 Service Available
                </p>
            </div>
        </div>
        <div class="footer-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>&copy; <?= date('Y') ?> KarachiRedBus. All rights reserved.</span>
            <span>Made with <i class="fas fa-heart" style="color:var(--primary)"></i> in Karachi</span>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?php if (isset($extraJS)) echo $extraJS; ?>
</body>
</html>
<?php ob_end_flush(); ?>
