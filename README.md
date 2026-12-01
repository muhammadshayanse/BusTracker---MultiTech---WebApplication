# KarachiRedBus - Setup Guide

## Quick Start (XAMPP)

### Step 1: Database Setup
1. XAMPP start karein (Apache + MySQL)
2. Browser mein jaein: http://localhost/phpmyadmin
3. "New" click karein → Database name: `bus_tracker` → Create
4. `database/database.sql` file import karein (Import tab → Choose File)

> **Important:** `database/database.sql` imports the schema and demo data without dropping existing tables or the database. For a clean reinstall, empty `bus_tracker` manually in phpMyAdmin first.

### Step 2: Project Access
- Website: http://localhost/BusTracker---MultiTech---WebApplication/
- Admin Panel: http://localhost/BusTracker---MultiTech---WebApplication/admin/login.php

### Step 3: Default Login Credentials

**Admin Login:**
- Email: admin@karachiredbus.com
- Password: admin123
- Change this development password before exposing the app outside your local machine.

**User Registration:**
- Register karein: /register.php

---

## Maps Setup
Live tracking uses Leaflet and works without a Google key. Admin and driver map panels need a Google Maps JavaScript API key. Add it as `GOOGLE_MAPS_API_KEY` in `.env`; without it, the pages show a setup message instead of a broken map.

GPS devices that send updates to `api/update_bus_location.php` must use an `X-GPS-TOKEN` header. Set a unique `GPS_UPDATE_TOKEN` in `.env`; requests from the admin panel can instead use an authenticated admin session and CSRF token.

Driver OTPs and invitation emails need valid Gmail SMTP credentials in `.env`. The included values are placeholders, so email delivery stays disabled until you configure them; the admin page provides a manual invitation link as a fallback.

---

## Project Structure

```
BusTracker---MultiTech---WebApplication/
├── index.php          → Home Page
├── booking.php        → Ticket Booking (4-step)
├── tracking.php       → Live GPS Tracking
├── routes.php         → All Routes
├── contact.php        → Contact Form
├── login.php          → User Login
├── register.php       → User Registration
├── profile.php        → User Profile + Booking History
├── logout.php         → Logout
│
├── admin/
│   ├── login.php      → Admin Login
│   ├── dashboard.php  → Admin Dashboard + Charts
│   ├── bookings.php   → Manage Bookings
│   ├── buses.php      → Bus CRUD
│   ├── drivers.php    → Driver CRUD
│   ├── employees.php  → Employee CRUD
│   ├── reports.php    → Revenue Reports + Charts
│   └── logout.php     → Admin Logout
│
├── includes/
│   ├── config.php     → DB Config + Helper Functions
│   ├── session.php    → Session + CSRF
│   ├── auth.php       → Login/Register/Logout Logic
│   ├── header.php     → HTML Head + Loading Screen
│   ├── navbar.php     → Top Navigation
│   ├── sidebar.php    → Admin Sidebar
│   └── footer.php     → Footer + Scripts
│
├── assets/
│   ├── css/style.css  → Premium Black/Red Theme
│   └── js/main.js     → Particles, Animations, AJAX
│
├── database/
│   ├── database.sql           → Complete Database Schema
│   ├── buses_migration.sql    → Bus Schema Migration
│   └── schedule_migration.sql → Schedule Schema Migration
```

---

## Features Implemented

✅ Premium Black + Red Theme (Glassmorphism)
✅ Floating Particles Animation
✅ Loading Screen
✅ Sticky Navbar
✅ Home Page (Hero, Booking Form, Stats, Routes, Features, Testimonials)
✅ 4-Step Booking System (Search → Bus → Seat Map → Confirm → Ticket)
✅ QR-ready Ticket Generation
✅ Live GPS Tracking (Google Maps)
✅ User Login/Register (CSRF + Password Hashing)
✅ User Profile (Edit + Password Change + Booking History)
✅ Admin Dashboard (Charts with Chart.js)
✅ Driver CRUD (Photo Upload, Pagination, Search)
✅ Bus CRUD (Route/Driver Assignment)
✅ Employee CRUD (Full Details)
✅ Bookings Management (Filter, Status Update)
✅ Reports (Revenue Charts, Payment Methods, Top Routes)
✅ Contact Form (Rating + DB Save)
✅ Routes Listing
✅ Security (Prepared Statements, XSS Protection, CSRF, Session Auth)
✅ Responsive Design (Mobile/Tablet/Desktop)

---

## Security Features
- PDO Prepared Statements (SQL Injection protection)
- password_hash() / password_verify() (bcrypt)
- CSRF Token on all forms
- htmlspecialchars() on all output (XSS protection)
- Session-based authentication
- HTTPOnly cookies
