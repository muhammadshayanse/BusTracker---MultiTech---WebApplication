// ============================================
// KarachiRedBus - Main JavaScript
// ============================================

// Loading Screen
window.addEventListener('load', () => {
    setTimeout(() => {
        const ls = document.getElementById('loading-screen');
        if (ls) ls.classList.add('hide');
    }, 1500);
});

// Floating Particles
(function createParticles() {
    const bg = document.getElementById('particles-bg');
    if (!bg) return;
    for (let i = 0; i < 25; i++) {
        const p = document.createElement('div');
        p.className = 'particle';
        p.style.cssText = `
            left: ${Math.random() * 100}%;
            width: ${Math.random() * 4 + 2}px;
            height: ${Math.random() * 4 + 2}px;
            animation-duration: ${Math.random() * 15 + 10}s;
            animation-delay: ${Math.random() * 10}s;
            opacity: ${Math.random() * 0.4 + 0.1};
        `;
        bg.appendChild(p);
    }
})();

// Counter Animation
function animateCounter(el) {
    const target = parseInt(el.dataset.target || el.textContent.replace(/\D/g, ''));
    const suffix = el.dataset.suffix || '';
    let current = 0;
    const step = Math.ceil(target / 60);
    const timer = setInterval(() => {
        current = Math.min(current + step, target);
        el.textContent = current.toLocaleString() + suffix;
        if (current >= target) clearInterval(timer);
    }, 30);
}

// Intersection Observer for counters
const counterObserver = new IntersectionObserver((entries) => {
    entries.forEach(e => {
        if (e.isIntersecting) {
            animateCounter(e.target);
            counterObserver.unobserve(e.target);
        }
    });
}, { threshold: 0.5 });

document.querySelectorAll('.stat-number[data-target]').forEach(el => counterObserver.observe(el));

// Fade-in on scroll
const fadeObserver = new IntersectionObserver((entries) => {
    entries.forEach(e => {
        if (e.isIntersecting) e.target.classList.add('fade-in');
    });
}, { threshold: 0.1 });

document.querySelectorAll('.glass-card, .stat-card, .route-card, .dash-stat').forEach(el => {
    fadeObserver.observe(el);
});

// Flash message auto-dismiss
setTimeout(() => {
    document.querySelectorAll('.alert-custom').forEach(a => {
        a.style.transition = 'opacity 0.5s';
        a.style.opacity = '0';
        setTimeout(() => a.remove(), 500);
    });
}, 4000);

// AJAX Helper
function ajaxPost(url, data, callback) {
    const formData = new FormData();
    Object.entries(data).forEach(([k, v]) => formData.append(k, v));
    fetch(url, { method: 'POST', body: formData })
        .then(r => r.json())
        .then(callback)
        .catch(err => console.error('AJAX Error:', err));
}

// Confirm Delete
function confirmDelete(url, name) {
    if (confirm(`Delete "${name}"? This cannot be undone.`)) {
        window.location.href = url;
    }
}

// Seat Selection
let selectedSeat = null;
document.querySelectorAll('.seat:not(.booked)').forEach(seat => {
    seat.addEventListener('click', function () {
        document.querySelectorAll('.seat.selected').forEach(s => s.classList.remove('selected'));
        this.classList.add('selected');
        selectedSeat = this.dataset.seat;
        const input = document.getElementById('selected_seat');
        if (input) input.value = selectedSeat;
    });
});

// Search filter for tables
const searchInput = document.getElementById('tableSearch');
if (searchInput) {
    searchInput.addEventListener('input', function () {
        const q = this.value.toLowerCase();
        document.querySelectorAll('tbody tr').forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
}

// Mobile sidebar toggle
const sidebarToggle = document.getElementById('sidebarToggle');
const sidebar = document.querySelector('.admin-sidebar');
if (sidebarToggle && sidebar) {
    sidebarToggle.addEventListener('click', () => sidebar.classList.toggle('open'));
}

// Print ticket
function printTicket() {
    window.print();
}

// Format currency
function formatPKR(amount) {
    return 'PKR ' + parseFloat(amount).toLocaleString('en-PK', { minimumFractionDigits: 2 });
}
