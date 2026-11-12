-- ============================================================
-- KarachiRedBus - Complete Merged Database Schema (FULL, single file)
-- Includes: base schema + driver live-tracking migration +
-- dynamic GPS migration + KRB-031 + NEW ROUTE R-11 (Saima Tower -> Tower Kharadar)
-- Import this ONE file in phpMyAdmin (SQL tab / Import) - no other
-- patch files are needed.
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- TRUE FRESH START: completely remove any old copy of this database first
DROP DATABASE IF EXISTS bus_tracker;
CREATE DATABASE bus_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bus_tracker;

DROP TABLE IF EXISTS driver_tracking_tokens;
DROP TABLE IF EXISTS driver_invitations;
DROP TABLE IF EXISTS driver_assignments;
DROP TABLE IF EXISTS driver_locations;
DROP TABLE IF EXISTS driver_accounts;
DROP TABLE IF EXISTS trips;
DROP TABLE IF EXISTS bus_locations;
DROP TABLE IF EXISTS route_stops;
DROP TABLE IF EXISTS route_departures;
DROP TABLE IF EXISTS seat_locks;
DROP TABLE IF EXISTS support_status;
DROP TABLE IF EXISTS bus_alerts;
DROP TABLE IF EXISTS support_tickets;
DROP TABLE IF EXISTS fuel_records;
DROP TABLE IF EXISTS system_logs;
DROP TABLE IF EXISTS gps_devices;
DROP TABLE IF EXISTS maintenance;
DROP TABLE IF EXISTS tickets;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS gps_tracking;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS buses;
DROP TABLE IF EXISTS routes;
DROP TABLE IF EXISTS stations;
DROP TABLE IF EXISTS drivers;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS admins;

-- ============================================================
-- CORE TABLES
-- ============================================================

CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    username VARCHAR(60) UNIQUE DEFAULT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('superadmin','admin','manager') DEFAULT 'admin',
    avatar VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive') DEFAULT 'active',
    last_login DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    phone VARCHAR(20) NOT NULL,
    password VARCHAR(255) NOT NULL,
    avatar VARCHAR(255) DEFAULT NULL,
    cnic VARCHAR(20) DEFAULT NULL,
    address TEXT DEFAULT NULL,
    status ENUM('active','inactive','banned') DEFAULT 'active',
    email_verified TINYINT(1) DEFAULT 0,
    remember_token VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    emp_id VARCHAR(20) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    phone VARCHAR(20) NOT NULL,
    cnic VARCHAR(20) UNIQUE NOT NULL,
    designation VARCHAR(100) NOT NULL,
    department VARCHAR(100) NOT NULL,
    salary DECIMAL(10,2) DEFAULT 0.00,
    join_date DATE NOT NULL,
    address TEXT DEFAULT NULL,
    avatar VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive','on_leave') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE drivers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    driver_id VARCHAR(20) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    cnic VARCHAR(20) UNIQUE NOT NULL,
    license_no VARCHAR(50) UNIQUE NOT NULL,
    license_expiry DATE NOT NULL,
    experience_years INT DEFAULT 0,
    address TEXT DEFAULT NULL,
    avatar VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive','on_duty','off_duty') DEFAULT 'active',
    rating DECIMAL(3,2) DEFAULT 5.00,
    total_trips INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(10) UNIQUE NOT NULL,
    city VARCHAR(100) NOT NULL,
    address TEXT DEFAULT NULL,
    latitude DECIMAL(10,8) DEFAULT NULL,
    longitude DECIMAL(11,8) DEFAULT NULL,
    status ENUM('active','inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE routes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    route_number VARCHAR(20) UNIQUE NOT NULL,
    name VARCHAR(150) NOT NULL,
    from_station_id INT NOT NULL,
    to_station_id INT NOT NULL,
    distance_km DECIMAL(8,2) NOT NULL,
    duration_minutes INT NOT NULL,
    base_fare DECIMAL(8,2) NOT NULL,
    stops TEXT DEFAULT NULL,
    status ENUM('active','inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (from_station_id) REFERENCES stations(id),
    FOREIGN KEY (to_station_id) REFERENCES stations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE route_departures (
    id INT AUTO_INCREMENT PRIMARY KEY,
    route_id INT NOT NULL,
    departure_time TIME NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_route_departure (route_id, departure_time),
    KEY idx_route_departure (route_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bus_alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('cancelled','special','delay','info') NOT NULL DEFAULT 'info',
    alert_date DATE NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bus_alerts_date_active (alert_date, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE buses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bus_number VARCHAR(20) UNIQUE NOT NULL,
    model VARCHAR(100) NOT NULL,
    capacity INT NOT NULL DEFAULT 40,
    route_id INT DEFAULT NULL,
    driver_id INT DEFAULT NULL,
    gps_device_id VARCHAR(50) DEFAULT NULL,
    ac TINYINT(1) DEFAULT 0,
    wifi TINYINT(1) DEFAULT 0,
    status ENUM('active','inactive','maintenance','on_route') DEFAULT 'active',
    last_maintenance DATE DEFAULT NULL,
    next_maintenance DATE DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL,
    FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_ref VARCHAR(20) UNIQUE NOT NULL,
    user_id INT NOT NULL,
    route_id INT NOT NULL,
    bus_id INT DEFAULT NULL,
    seat_number VARCHAR(10) NOT NULL,
    journey_date DATE NOT NULL,
    departure_time TIME NOT NULL,
    passenger_name VARCHAR(100) NOT NULL,
    passenger_phone VARCHAR(20) NOT NULL,
    passenger_cnic VARCHAR(20) DEFAULT NULL,
    passenger_gender ENUM('male','female') DEFAULT NULL,
    fare DECIMAL(8,2) NOT NULL,
    status ENUM('pending','confirmed','cancelled','completed') DEFAULT 'pending',
    qr_code VARCHAR(255) DEFAULT NULL,
    booked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (route_id) REFERENCES routes(id),
    FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    payment_ref VARCHAR(30) UNIQUE NOT NULL,
    booking_id INT NOT NULL,
    user_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    method ENUM('cash','card','jazzcash','easypaisa') NOT NULL,
    status ENUM('pending','completed','failed','refunded') DEFAULT 'pending',
    transaction_id VARCHAR(100) DEFAULT NULL,
    paid_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gps_tracking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bus_id INT NOT NULL,
    latitude DECIMAL(10,8) NOT NULL,
    longitude DECIMAL(11,8) NOT NULL,
    speed DECIMAL(5,2) DEFAULT 0.00,
    heading DECIMAL(5,2) DEFAULT 0.00,
    status ENUM('moving','stopped','idle') DEFAULT 'idle',
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    admin_id INT DEFAULT NULL,
    sender_type VARCHAR(50) DEFAULT NULL,
    ticket_no VARCHAR(50) DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    reply TEXT DEFAULT NULL,
    type ENUM('info','success','warning','danger') DEFAULT 'info',
    notif_type ENUM('booking_confirmed','booking_cancelled','bus_delayed',
             'bus_arriving','bus_arrived','route_updated','announcement','admin_reply','contact_message','payment_success','payment_failed','payment_alert') DEFAULT 'announcement',
    channel ENUM('web','sms','email','push') DEFAULT 'web',
    status ENUM('unread','read','replied') NOT NULL DEFAULT 'unread',
    is_read TINYINT(1) DEFAULT 0,
    read_at TIMESTAMP NULL DEFAULT NULL,
    replied_at TIMESTAMP NULL DEFAULT NULL,
    sent_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    ticket_no VARCHAR(30) DEFAULT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    reply TEXT DEFAULT NULL,
    status ENUM('unread','read','replied') NOT NULL DEFAULT 'unread',
    priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
    assigned_to INT DEFAULT NULL,
    assigned_at TIMESTAMP NULL DEFAULT NULL,
    internal_notes TEXT DEFAULT NULL,
    last_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    replied_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_contact_status_created (status, created_at),
    INDEX idx_contact_priority (priority),
    INDEX idx_contact_ticket_no (ticket_no),
    INDEX idx_contact_assigned (assigned_to),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_conversations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(30) NOT NULL,
    sender_type ENUM('user','admin','system') NOT NULL DEFAULT 'user',
    sender_id INT DEFAULT NULL,
    sender_name VARCHAR(100) DEFAULT NULL,
    message TEXT NOT NULL,
    visible_to_user TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_support_conv_ticket (ticket_no, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_threads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(30) NOT NULL UNIQUE,
    user_id INT DEFAULT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
    priority ENUM('low','medium','high','urgent','critical') NOT NULL DEFAULT 'medium',
    assigned_to INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (assigned_to) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_support_threads_ticket (ticket_no),
    INDEX idx_support_threads_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(30) NOT NULL,
    reply_id INT DEFAULT NULL,
    sender_id INT DEFAULT NULL,
    receiver_id INT DEFAULT NULL,
    sender_type ENUM('user','admin','system') NOT NULL DEFAULT 'user',
    receiver_type ENUM('user','admin','system') NOT NULL DEFAULT 'admin',
    message TEXT NOT NULL,
    attachment VARCHAR(255) DEFAULT NULL,
    status ENUM('sent','delivered','seen','deleted') NOT NULL DEFAULT 'sent',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    edited_at TIMESTAMP NULL DEFAULT NULL,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_support_messages_ticket (ticket_no, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    ticket_no VARCHAR(30) DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type VARCHAR(50) DEFAULT 'info',
    notif_type VARCHAR(50) DEFAULT 'announcement',
    status ENUM('unread','read','replied') NOT NULL DEFAULT 'unread',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    INDEX idx_support_notifications_ticket (ticket_no, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_attachments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(30) NOT NULL,
    conversation_id INT DEFAULT NULL,
    uploaded_by ENUM('user','admin') NOT NULL DEFAULT 'user',
    uploaded_by_id INT DEFAULT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size INT NOT NULL,
    visible_to_user TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_support_attach_ticket (ticket_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_activity (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(30) NOT NULL,
    action VARCHAR(120) NOT NULL,
    details TEXT DEFAULT NULL,
    actor_type ENUM('admin','user','system') NOT NULL DEFAULT 'admin',
    actor_id INT DEFAULT NULL,
    actor_name VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_support_activity_ticket (ticket_no, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_status (
    code VARCHAR(50) PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE seat_locks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bus_id INT NOT NULL,
    route_id INT NOT NULL,
    seat_number VARCHAR(20) NOT NULL,
    journey_date DATE NOT NULL,
    departure_time TIME NOT NULL,
    user_id INT NOT NULL,
    lock_time DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'reserved',
    booking_ref VARCHAR(50) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_seat_lock_lookup (bus_id, journey_date, seat_number, status),
    KEY idx_seat_lock_user (user_id, status),
    KEY idx_seat_lock_expiry (expires_at, status),
    KEY idx_seat_lock_route_date_dep (route_id, journey_date, departure_time, status),
    KEY idx_seat_lock_seat_date_dep (seat_number, journey_date, departure_time, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- FEATURE TABLES
-- ============================================================

CREATE TABLE tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_ref VARCHAR(20) UNIQUE NOT NULL,
    booking_id INT NOT NULL,
    user_id INT NOT NULL,
    qr_data TEXT DEFAULT NULL,
    status ENUM('active','used','cancelled','expired') DEFAULT 'active',
    issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    used_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE maintenance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bus_id INT NOT NULL,
    type ENUM('routine','repair','inspection','fuel') DEFAULT 'routine',
    description TEXT NOT NULL,
    cost DECIMAL(10,2) DEFAULT 0.00,
    mechanic_name VARCHAR(100) DEFAULT NULL,
    scheduled_date DATE NOT NULL,
    completed_date DATE DEFAULT NULL,
    status ENUM('scheduled','in_progress','completed','cancelled') DEFAULT 'scheduled',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE gps_devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(50) UNIQUE NOT NULL,
    device_name VARCHAR(100) NOT NULL,
    bus_id INT DEFAULT NULL,
    sim_number VARCHAR(20) DEFAULT NULL,
    firmware_version VARCHAR(20) DEFAULT NULL,
    battery_level INT DEFAULT 100,
    signal_strength INT DEFAULT 100,
    status ENUM('active','inactive','offline','faulty') DEFAULT 'active',
    last_ping TIMESTAMP NULL DEFAULT NULL,
    installed_date DATE DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE system_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_type ENUM('admin','user') DEFAULT 'admin',
    user_id INT DEFAULT NULL,
    user_name VARCHAR(100) DEFAULT NULL,
    action VARCHAR(200) NOT NULL,
    module VARCHAR(100) DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent TEXT DEFAULT NULL,
    details TEXT DEFAULT NULL,
    level ENUM('info','warning','error','critical') DEFAULT 'info',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fuel_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bus_id INT NOT NULL,
    driver_id INT DEFAULT NULL,
    liters DECIMAL(8,2) NOT NULL,
    cost_per_liter DECIMAL(6,2) NOT NULL,
    total_cost DECIMAL(10,2) NOT NULL,
    odometer_reading INT DEFAULT NULL,
    fuel_station VARCHAR(150) DEFAULT NULL,
    filled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    notes TEXT DEFAULT NULL,
    FOREIGN KEY (bus_id)    REFERENCES buses(id)   ON DELETE CASCADE,
    FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(20) UNIQUE NOT NULL,
    user_id INT DEFAULT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    category ENUM('general','booking','payment','technical','complaint','other') DEFAULT 'general',
    priority ENUM('low','medium','high','urgent') DEFAULT 'medium',
    status ENUM('open','in_progress','resolved','closed') DEFAULT 'open',
    assigned_to INT DEFAULT NULL,
    response TEXT DEFAULT NULL,
    responded_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- LIVE TRACKING TABLES
-- ============================================================

CREATE TABLE route_stops (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    route_id     INT NOT NULL,
    stop_name    VARCHAR(120) NOT NULL,
    stop_order   TINYINT UNSIGNED NOT NULL,
    latitude     DECIMAL(10,8) NOT NULL,
    longitude    DECIMAL(11,8) NOT NULL,
    distance_km  DECIMAL(6,2) DEFAULT 0.00,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_route_order (route_id, stop_order),
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bus Locations Table (current live position, one row per bus)
CREATE TABLE bus_locations (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    bus_id      INT NOT NULL UNIQUE,
    route_id    INT DEFAULT NULL,
    latitude    DECIMAL(10,8) NOT NULL,
    longitude   DECIMAL(11,8) NOT NULL,
    speed       DECIMAL(5,2)  DEFAULT 0.00,
    heading     DECIMAL(6,2)  DEFAULT 0.00,
    passengers  SMALLINT      DEFAULT 0,
    status      ENUM('moving','stopped','idle') DEFAULT 'idle',
    stop_index  TINYINT       DEFAULT 0,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_bus (bus_id),
    FOREIGN KEY (bus_id)   REFERENCES buses(id)  ON DELETE CASCADE,
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE trips (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    bus_id       INT NOT NULL,
    route_id     INT NOT NULL,
    driver_id    INT DEFAULT NULL,
    status       ENUM('scheduled','active','completed','cancelled') DEFAULT 'scheduled',
    started_at   TIMESTAMP NULL DEFAULT NULL,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_bus_trip (bus_id),
    FOREIGN KEY (bus_id)    REFERENCES buses(id)   ON DELETE CASCADE,
    FOREIGN KEY (route_id)  REFERENCES routes(id)  ON DELETE CASCADE,
    FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- DRIVER PORTAL TABLES
-- ============================================================

CREATE TABLE driver_accounts (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    driver_id     INT NOT NULL UNIQUE,
    gmail         VARCHAR(150) NOT NULL UNIQUE,
    otp_code      VARCHAR(6)   DEFAULT NULL,
    otp_expires   DATETIME     DEFAULT NULL,
    otp_verified  TINYINT(1)   DEFAULT 0,
    otp_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    session_token VARCHAR(64)  DEFAULT NULL,
    is_online     TINYINT(1)   DEFAULT 0,
    last_seen     DATETIME     DEFAULT NULL,
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Driver Live Locations (is_online + unique key on driver_id merged in directly)
CREATE TABLE driver_locations (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    driver_id   INT NOT NULL UNIQUE,
    bus_id      INT DEFAULT NULL,
    latitude    DECIMAL(10,8) NOT NULL,
    longitude   DECIMAL(11,8) NOT NULL,
    speed       DECIMAL(5,2)  DEFAULT 0.00,
    heading     DECIMAL(5,2)  DEFAULT 0.00,
    is_online   TINYINT(1)    NOT NULL DEFAULT 0,
    updated_at  DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE,
    FOREIGN KEY (bus_id)    REFERENCES buses(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE driver_assignments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    driver_id   INT NOT NULL,
    bus_id      INT NOT NULL,
    route_id    INT DEFAULT NULL,
    assigned_by INT DEFAULT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status      ENUM('active','completed','cancelled') DEFAULT 'active',
    FOREIGN KEY (driver_id)   REFERENCES drivers(id)  ON DELETE CASCADE,
    FOREIGN KEY (bus_id)      REFERENCES buses(id)    ON DELETE CASCADE,
    FOREIGN KEY (route_id)    REFERENCES routes(id)   ON DELETE SET NULL,
    FOREIGN KEY (assigned_by) REFERENCES admins(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE driver_invitations (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    driver_id    INT          NOT NULL,
    bus_id       INT          NOT NULL,
    route_id     INT          DEFAULT NULL,
    driver_email VARCHAR(150) NOT NULL,
    token        VARCHAR(64)  NOT NULL UNIQUE,
    expires_at   DATETIME     NOT NULL,
    status       ENUM('pending','accepted','expired') DEFAULT 'pending',
    created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (driver_id) REFERENCES drivers(id)  ON DELETE CASCADE,
    FOREIGN KEY (bus_id)    REFERENCES buses(id)     ON DELETE CASCADE,
    FOREIGN KEY (route_id)  REFERENCES routes(id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Driver Tracking Tokens (merged in from live-tracking migration)
CREATE TABLE driver_tracking_tokens (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    driver_id  INT UNSIGNED NOT NULL,
    bus_id     INT UNSIGNED DEFAULT NULL,
    token      VARCHAR(64)  NOT NULL UNIQUE,
    status     ENUM('active','used','expired','revoked') NOT NULL DEFAULT 'active',
    expires_at DATETIME     NOT NULL,
    used_at    DATETIME     DEFAULT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token  (token),
    INDEX idx_driver (driver_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- SAMPLE DATA
-- ============================================================

-- Default Admin
-- Change this development password after the first login.
INSERT INTO admins (name, username, email, phone, password, role, status) VALUES
('Super Admin', 'super_admin', 'admin@karachiredbus.com', '0300-0000000', '$2y$12$bYt3g1SMooAmxu6P0J0CTeOxwi0DxCqMl0.wK9n0CTj36W8rxXJci', 'superadmin', 'active');

-- Stations (14 original + 2 new for route R-11)
INSERT INTO stations (name, code, city, address, latitude, longitude) VALUES
('Karachi City Terminal', 'KCT', 'Karachi', 'M.A. Jinnah Road, Karachi', 24.8607, 67.0011),
('Saddar Bus Stop', 'SBS', 'Karachi', 'Saddar, Karachi', 24.8553, 67.0104),
('Gulshan-e-Iqbal', 'GEI', 'Karachi', 'Gulshan-e-Iqbal, Karachi', 24.9215, 67.0956),
('North Nazimabad', 'NNZ', 'Karachi', 'North Nazimabad, Karachi', 24.948, 67.035),
('Clifton', 'CLF', 'Karachi', 'Clifton, Karachi', 24.8138, 67.03),
('Korangi', 'KRG', 'Karachi', 'Korangi, Karachi', 24.83, 67.12),
('Malir', 'MLR', 'Karachi', 'Malir, Karachi', 24.89, 67.2),
('Landhi', 'LDH', 'Karachi', 'Landhi, Karachi', 24.86, 67.18),
('Nazimabad', 'NZB', 'Karachi', 'Nazimabad, Karachi', 24.905, 67.033),
('Orangi Town', 'ORT', 'Karachi', 'Orangi Town, Karachi', 24.945, 66.995),
('Gulistan-e-Jauhar', 'GEJ', 'Karachi', 'Gulistan-e-Jauhar, Karachi', 24.918, 67.132),
('Tariq Road', 'TRD', 'Karachi', 'Tariq Road, Karachi', 24.865, 67.062),
('DHA Phase 6', 'DHA', 'Karachi', 'Defence Housing Authority, Karachi', 24.8, 67.055),
('Jinnah International Airport', 'JIA', 'Karachi', 'Airport Road, Karachi', 24.9008, 67.1681),
('Saima Tower', 'SMT', 'Karachi', 'Block H, North Nazimabad, Karachi', 24.9480, 67.0350),
('Tower Kharadar', 'TWK', 'Karachi', 'Tower, Kharadar, Karachi', 24.8570, 66.9950);

-- Routes (10 original + 1 new: R-11 Saima Tower -> Tower Kharadar)
INSERT INTO routes (route_number, name, from_station_id, to_station_id, distance_km, duration_minutes, base_fare) VALUES
('R-01', 'Saddar to Gulshan Express', 2, 3, 12.5, 45, 50.00),
('R-02', 'City Terminal to North Nazimabad', 1, 4, 15.0, 55, 60.00),
('R-03', 'Clifton to Korangi', 5, 6, 18.0, 65, 70.00),
('R-04', 'Saddar to Malir', 2, 7, 22.0, 80, 90.00),
('R-05', 'City Terminal to Landhi', 1, 8, 25.0, 90, 100.00),
('R-06', 'Nazimabad to Gulistan-e-Jauhar', 9, 11, 16.5, 60, 65.00),
('R-07', 'Orangi Town to Saddar', 10, 2, 19.0, 70, 75.00),
('R-08', 'Tariq Road to DHA Phase 6', 12, 13, 10.0, 35, 45.00),
('R-09', 'City Terminal to Airport', 1, 14, 24.0, 85, 95.00),
('R-10', 'North Nazimabad to Korangi', 4, 6, 20.0, 75, 85.00),
('R-11', 'Saima Tower to Tower Kharadar', 15, 16, 17.0, 65, 70.00);

-- Drivers (30 original + 1 new: DRV-031 for KRB-031)
INSERT INTO drivers (driver_id, name, phone, cnic, license_no, license_expiry, experience_years, status) VALUES
('DRV-001', 'Muhammad Ali', '0340-1000137', '42101-1000097-1', 'LIC-KHI-001', '2027-02-28', 4, 'active'),
('DRV-002', 'Ahmed Hassan', '0307-1000274', '42102-1000194-2', 'LIC-KHI-002', '2028-03-28', 5, 'active'),
('DRV-003', 'Imran Khan', '0301-1000411', '42103-1000291-3', 'LIC-KHI-003', '2026-04-28', 6, 'active'),
('DRV-004', 'Zubair Ahmed', '0347-1000548', '42104-1000388-4', 'LIC-KHI-004', '2027-05-28', 7, 'on_duty'),
('DRV-005', 'Waseem Akram', '0317-1000685', '42105-1000485-5', 'LIC-KHI-005', '2028-06-28', 8, 'active'),
('DRV-006', 'Kashif Raza', '0315-1000822', '42106-1000582-6', 'LIC-KHI-006', '2026-07-28', 9, 'active'),
('DRV-007', 'Naveed Iqbal', '0314-1000959', '42107-1000679-7', 'LIC-KHI-007', '2027-08-28', 10, 'active'),
('DRV-008', 'Shahid Mehmood', '0308-1001096', '42108-1000776-8', 'LIC-KHI-008', '2028-09-28', 11, 'on_duty'),
('DRV-009', 'Faisal Nadeem', '0347-1001233', '42109-1000873-9', 'LIC-KHI-009', '2026-10-28', 12, 'active'),
('DRV-010', 'Aamir Sohail', '0306-1001370', '42110-1000970-0', 'LIC-KHI-010', '2027-11-28', 3, 'active'),
('DRV-011', 'Adnan Siddiqui', '0343-1001507', '42111-1001067-1', 'LIC-KHI-011', '2028-12-28', 4, 'active'),
('DRV-012', 'Rizwan Butt', '0347-1001644', '42112-1001164-2', 'LIC-KHI-012', '2026-01-28', 5, 'on_duty'),
('DRV-013', 'Junaid Malik', '0334-1001781', '42113-1001261-3', 'LIC-KHI-013', '2027-02-28', 6, 'active'),
('DRV-014', 'Sajid Farooq', '0305-1001918', '42114-1001358-4', 'LIC-KHI-014', '2028-03-28', 7, 'active'),
('DRV-015', 'Tariq Javed', '0337-1002055', '42115-1001455-5', 'LIC-KHI-015', '2026-04-28', 8, 'active'),
('DRV-016', 'Asif Iqbal', '0327-1002192', '42116-1001552-6', 'LIC-KHI-016', '2027-05-28', 9, 'on_duty'),
('DRV-017', 'Yasir Shah', '0302-1002329', '42117-1001649-7', 'LIC-KHI-017', '2028-06-28', 10, 'active'),
('DRV-018', 'Hamza Sheikh', '0301-1002466', '42118-1001746-8', 'LIC-KHI-018', '2026-07-28', 11, 'active'),
('DRV-019', 'Salman Qureshi', '0305-1002603', '42119-1001843-9', 'LIC-KHI-019', '2027-08-28', 12, 'active'),
('DRV-020', 'Danish Kaneria', '0313-1002740', '42120-1001940-0', 'LIC-KHI-020', '2028-09-28', 3, 'on_duty'),
('DRV-021', 'Younis Baig', '0314-1002877', '42121-1002037-1', 'LIC-KHI-021', '2026-10-28', 4, 'active'),
('DRV-022', 'Misbah Ansari', '0332-1003014', '42122-1002134-2', 'LIC-KHI-022', '2027-11-28', 5, 'active'),
('DRV-023', 'Shoaib Aslam', '0338-1003151', '42123-1002231-3', 'LIC-KHI-023', '2028-12-28', 6, 'active'),
('DRV-024', 'Fawad Chaudhry', '0301-1003288', '42124-1002328-4', 'LIC-KHI-024', '2026-01-28', 7, 'on_duty'),
('DRV-025', 'Umar Gul', '0335-1003425', '42125-1002425-5', 'LIC-KHI-025', '2027-02-28', 8, 'active'),
('DRV-026', 'Sarfraz Nadeem', '0312-1003562', '42126-1002522-6', 'LIC-KHI-026', '2028-03-28', 9, 'active'),
('DRV-027', 'Wahab Riaz', '0345-1003699', '42127-1002619-7', 'LIC-KHI-027', '2026-04-28', 10, 'active'),
('DRV-028', 'Mohsin Raza', '0341-1003836', '42128-1002716-8', 'LIC-KHI-028', '2027-05-28', 11, 'on_duty'),
('DRV-029', 'Abid Khan', '0344-1003973', '42129-1002813-9', 'LIC-KHI-029', '2028-06-28', 12, 'active'),
('DRV-030', 'Iftikhar Ahmed', '0334-1004110', '42130-1002910-0', 'LIC-KHI-030', '2026-07-28', 3, 'active'),
('DRV-031', 'Khalid Mehmood', '0300-3100031', '42131-3100031-1', 'LIC-KHI-031', '2027-12-31', 5, 'active');

-- Buses (30 original + 1 new: KRB-031 on route R-11 with driver DRV-031)
INSERT INTO buses (bus_number, model, capacity, route_id, driver_id, ac, wifi, status) VALUES
('KRB-001', 'Hino Blue Ribbon', 45, 1, 1, 1, 0, 'active'),
('KRB-002', 'Yutong ZK6122', 42, 2, 2, 1, 0, 'on_route'),
('KRB-003', 'King Long XMQ6127', 45, 3, 3, 0, 0, 'active'),
('KRB-004', 'Daewoo BH120', 48, 4, 4, 1, 1, 'on_route'),
('KRB-005', 'Hino AK1J', 44, 5, 5, 1, 0, 'active'),
('KRB-006', 'Mercedes-Benz O500', 40, 6, 6, 0, 0, 'on_route'),
('KRB-007', 'Isuzu Journey Q', 42, 7, 7, 1, 0, 'active'),
('KRB-008', 'Higer KLQ6129', 50, 8, 8, 1, 1, 'on_route'),
('KRB-009', 'Hino Blue Ribbon', 45, 9, 9, 0, 0, 'active'),
('KRB-010', 'Yutong ZK6122', 44, 10, NULL, 1, 0, 'maintenance'),
('KRB-011', 'King Long XMQ6127', 44, 1, 11, 1, 0, 'active'),
('KRB-012', 'Daewoo BH120', 42, 2, 12, 0, 1, 'on_route'),
('KRB-013', 'Hino AK1J', 42, 3, 13, 1, 0, 'active'),
('KRB-014', 'Mercedes-Benz O500', 44, 4, 14, 1, 0, 'on_route'),
('KRB-015', 'Isuzu Journey Q', 40, 5, 15, 0, 0, 'active'),
('KRB-016', 'Higer KLQ6129', 40, 6, 16, 1, 1, 'on_route'),
('KRB-017', 'Hino Blue Ribbon', 45, 7, 17, 1, 0, 'active'),
('KRB-018', 'Yutong ZK6122', 40, 8, 18, 0, 0, 'on_route'),
('KRB-019', 'King Long XMQ6127', 44, 9, 19, 1, 0, 'active'),
('KRB-020', 'Daewoo BH120', 44, 10, NULL, 1, 1, 'maintenance'),
('KRB-021', 'Hino AK1J', 48, 1, 21, 0, 0, 'active'),
('KRB-022', 'Mercedes-Benz O500', 44, 2, 22, 1, 0, 'on_route'),
('KRB-023', 'Isuzu Journey Q', 40, 3, 23, 1, 0, 'active'),
('KRB-024', 'Higer KLQ6129', 50, 4, 24, 0, 1, 'on_route'),
('KRB-025', 'Hino Blue Ribbon', 45, 5, 25, 1, 0, 'active'),
('KRB-026', 'Yutong ZK6122', 48, 6, 26, 1, 0, 'on_route'),
('KRB-027', 'King Long XMQ6127', 40, 7, 27, 0, 0, 'active'),
('KRB-028', 'Daewoo BH120', 45, 8, 28, 1, 1, 'on_route'),
('KRB-029', 'Hino AK1J', 40, 9, 29, 1, 0, 'active'),
('KRB-030', 'Mercedes-Benz O500', 48, 10, NULL, 0, 0, 'maintenance'),
('KRB-031', 'Hino Blue Ribbon', 45, 11, 31, 1, 0, 'active');

-- Employees
INSERT INTO employees (emp_id, name, email, phone, cnic, designation, department, salary, join_date, status) VALUES
('EMP-001', 'Rashid Mehmood', 'rashid@karachiredbus.com', '0311-1111111', '42201-1111111-1', 'Operations Manager', 'Operations', 85000.00, '2020-01-15', 'active'),
('EMP-002', 'Fatima Zahra', 'fatima@karachiredbus.com', '0312-2222222', '42201-2222222-2', 'Ticket Agent', 'Sales', 45000.00, '2021-03-01', 'active'),
('EMP-003', 'Bilal Hussain', 'bilal@karachiredbus.com', '0313-3333333', '42201-3333333-3', 'Mechanic', 'Maintenance', 55000.00, '2019-07-20', 'active'),
('EMP-004', 'Ayesha Siddiqua', 'ayesha@karachiredbus.com', '0314-4444444', '42201-4444444-4', 'Customer Support Lead', 'Support', 50000.00, '2022-02-10', 'active'),
('EMP-005', 'Hassan Raza', 'hassan@karachiredbus.com', '0315-5555555', '42201-5555555-5', 'Fleet Supervisor', 'Operations', 60000.00, '2021-11-05', 'active');

-- Users
INSERT INTO users (name, email, phone, password, status, email_verified) VALUES
('Test User', 'user@karachiredbus.com', '0300-9999999', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active', 1),
('Ali Hassan', 'ali.hassan@example.com', '0300-1111111', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active', 1),
('Fatima Malik', 'fatima.malik@example.com', '0301-2222222', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active', 1),
('Usman Ahmed', 'usman.ahmed@example.com', '0302-3333333', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active', 1),
('Sara Khan', 'sara.khan@example.com', '0303-4444444', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'active', 1);

-- Sample Bookings (one per route, incl. new R-11)
INSERT INTO bookings (booking_ref, user_id, route_id, bus_id, seat_number, journey_date, departure_time, passenger_name, passenger_phone, passenger_cnic, passenger_gender, fare, status, qr_code) VALUES
('REF-R-01-A', 1, 1, 1, 'A1', CURDATE(), '08:00:00', 'Ali Hassan', '0301-1000011', '42101-1234567-1', 'female', 50.00, 'confirmed', 'qr_R-01_a.png'),
('REF-R-02-A', 2, 2, 4, 'A1', CURDATE(), '08:00:00', 'Fatima Malik', '0302-1000022', '42102-1234567-2', 'male', 60.00, 'confirmed', 'qr_R-02_a.png'),
('REF-R-03-A', 3, 3, 7, 'A1', CURDATE(), '08:00:00', 'Usman Ahmed', '0303-1000033', '42103-1234567-3', 'female', 70.00, 'confirmed', 'qr_R-03_a.png'),
('REF-R-04-A', 4, 4, 10, 'A1', CURDATE(), '08:00:00', 'Sara Khan', '0304-1000044', '42104-1234567-4', 'male', 90.00, 'confirmed', 'qr_R-04_a.png'),
('REF-R-05-A', 5, 5, 13, 'A1', CURDATE(), '08:00:00', 'Bilal Hussain', '0305-1000055', '42105-1234567-5', 'female', 100.00, 'confirmed', 'qr_R-05_a.png'),
('REF-R-06-A', 1, 6, 16, 'A1', CURDATE(), '08:00:00', 'Nadia Zahra', '0306-1000066', '42106-1234567-6', 'male', 65.00, 'confirmed', 'qr_R-06_a.png'),
('REF-R-07-A', 2, 7, 19, 'A1', CURDATE(), '08:00:00', 'Kamran Baig', '0307-1000077', '42107-1234567-7', 'female', 75.00, 'confirmed', 'qr_R-07_a.png'),
('REF-R-08-A', 3, 8, 22, 'A1', CURDATE(), '08:00:00', 'Tariq Mehmood', '0308-1000088', '42108-1234567-8', 'male', 45.00, 'confirmed', 'qr_R-08_a.png'),
('REF-R-09-A', 4, 9, 25, 'A1', CURDATE(), '08:00:00', 'Ayesha Noor', '0300-1000099', '42109-1234567-0', 'female', 95.00, 'confirmed', 'qr_R-09_a.png'),
('REF-R-10-A', 5, 10, 28, 'A1', CURDATE(), '08:00:00', 'Zainab Fatima', '0301-1000110', '421010-1234567-1', 'male', 85.00, 'confirmed', 'qr_R-10_a.png'),
('REF-R-11-A', 1, 11, 31, 'A1', CURDATE(), '08:00:00', 'Khalid Mehmood', '0300-3100031', '42131-1234567-1', 'male', 70.00, 'confirmed', 'qr_R-11_a.png');

-- Sample Payments (matching the bookings above)
INSERT INTO payments (payment_ref, booking_id, user_id, amount, method, status) VALUES
('PAY-001', 1, 1, 50.00, 'card', 'completed'),
('PAY-002', 2, 2, 60.00, 'cash', 'completed'),
('PAY-003', 3, 3, 70.00, 'easypaisa', 'completed'),
('PAY-004', 4, 4, 90.00, 'jazzcash', 'completed'),
('PAY-005', 5, 5, 100.00, 'card', 'completed'),
('PAY-006', 6, 1, 65.00, 'cash', 'completed'),
('PAY-007', 7, 2, 75.00, 'easypaisa', 'completed'),
('PAY-008', 8, 3, 45.00, 'jazzcash', 'completed'),
('PAY-009', 9, 4, 95.00, 'card', 'completed'),
('PAY-010', 10, 5, 85.00, 'cash', 'completed'),
('PAY-011', 11, 1, 70.00, 'card', 'completed');

-- GPS Tracking snapshot (one row per bus, incl. bus 31)
INSERT INTO gps_tracking (bus_id, latitude, longitude, speed, heading, status) VALUES
(1, 24.85116357, 67.01297280, 51.0, 225, 'moving'),
(2, 24.86224704, 67.00519144, 21.6, 135, 'moving'),
(3, 24.81926137, 67.03970443, 49.9, 45, 'moving'),
(4, 24.85290252, 67.00946821, 49.2, 90, 'moving'),
(5, 24.85810362, 66.99529014, 29.3, 45, 'moving'),
(6, 24.90718262, 67.02642277, 45.5, 90, 'moving'),
(7, 24.94424520, 66.99039896, 52.4, 135, 'moving'),
(8, 24.86869229, 67.06885704, 47.2, 135, 'moving'),
(9, 24.86713605, 67.00720092, 34.0, 45, 'moving'),
(10, 24.94221966, 67.04385819, 0.0, 225, 'stopped'),
(11, 24.84955253, 67.01038463, 51.0, 315, 'moving'),
(12, 24.85355743, 66.99389261, 46.1, 180, 'moving'),
(13, 24.81874028, 67.02856868, 40.4, 225, 'moving'),
(14, 24.84968642, 67.02035075, 37.8, 45, 'moving'),
(15, 24.86581564, 67.00832206, 25.3, 90, 'moving'),
(16, 24.91084159, 67.03144320, 22.2, 270, 'moving'),
(17, 24.94691777, 66.99436100, 28.8, 0, 'moving'),
(18, 24.86860567, 67.05429103, 51.0, 180, 'moving'),
(19, 24.86607197, 66.99790351, 30.3, 90, 'moving'),
(20, 24.94707447, 67.04407632, 0.0, 180, 'stopped'),
(21, 24.86473776, 67.01563924, 37.8, 45, 'moving'),
(22, 24.86811037, 66.99706890, 42.4, 135, 'moving'),
(23, 24.80685679, 67.03525022, 38.9, 0, 'moving'),
(24, 24.85727889, 67.01017211, 23.9, 225, 'moving'),
(25, 24.86827444, 67.00773331, 30.8, 0, 'moving'),
(26, 24.89981743, 67.03434714, 22.8, 315, 'moving'),
(27, 24.95132047, 67.00455969, 38.6, 90, 'moving'),
(28, 24.85756783, 67.06150565, 39.2, 180, 'moving'),
(29, 24.86125348, 67.00323188, 53.8, 135, 'moving'),
(30, 24.95225898, 67.03297985, 0.0, 225, 'stopped'),
(31, 24.94800000, 67.03500000, 0.0, 180, 'idle');

-- GPS Devices (one per bus, incl. bus 31)
INSERT INTO gps_devices (device_id, device_name, bus_id, sim_number, firmware_version, battery_level, signal_strength, status, last_ping, installed_date) VALUES
('GPS-KRB-001', 'Tracker Unit 1', 1, '0300-1000001', 'v2.3.8', 83, 93, 'active', NOW(), '2024-01-15'),
('GPS-KRB-002', 'Tracker Unit 2', 2, '0300-1000002', 'v2.2.0', 83, 67, 'active', NOW(), '2024-01-15'),
('GPS-KRB-003', 'Tracker Unit 3', 3, '0300-1000003', 'v2.4.1', 70, 74, 'active', NOW(), '2024-01-15'),
('GPS-KRB-004', 'Tracker Unit 4', 4, '0300-1000004', 'v2.3.8', 59, 81, 'active', NOW(), '2024-01-15'),
('GPS-KRB-005', 'Tracker Unit 5', 5, '0300-1000005', 'v2.2.0', 56, 97, 'active', NOW(), '2024-01-15'),
('GPS-KRB-006', 'Tracker Unit 6', 6, '0300-1000006', 'v2.4.1', 90, 74, 'active', NOW(), '2024-01-15'),
('GPS-KRB-007', 'Tracker Unit 7', 7, '0300-1000007', 'v2.3.8', 92, 74, 'active', NOW(), '2024-01-15'),
('GPS-KRB-008', 'Tracker Unit 8', 8, '0300-1000008', 'v2.2.0', 55, 64, 'active', NOW(), '2024-01-15'),
('GPS-KRB-009', 'Tracker Unit 9', 9, '0300-1000009', 'v2.4.1', 95, 63, 'active', NOW(), '2024-01-15'),
('GPS-KRB-010', 'Tracker Unit 10', 10, '0300-1000010', 'v2.3.8', 15, 30, 'faulty', DATE_SUB(NOW(), INTERVAL 2 DAY), '2024-01-15'),
('GPS-KRB-011', 'Tracker Unit 11', 11, '0300-1000011', 'v2.2.0', 69, 64, 'active', NOW(), '2024-01-15'),
('GPS-KRB-012', 'Tracker Unit 12', 12, '0300-1000012', 'v2.4.1', 57, 81, 'active', NOW(), '2024-01-15'),
('GPS-KRB-013', 'Tracker Unit 13', 13, '0300-1000013', 'v2.3.8', 59, 92, 'active', NOW(), '2024-01-15'),
('GPS-KRB-014', 'Tracker Unit 14', 14, '0300-1000014', 'v2.2.0', 70, 77, 'active', NOW(), '2024-01-15'),
('GPS-KRB-015', 'Tracker Unit 15', 15, '0300-1000015', 'v2.4.1', 97, 91, 'active', NOW(), '2024-01-15'),
('GPS-KRB-016', 'Tracker Unit 16', 16, '0300-1000016', 'v2.3.8', 68, 94, 'active', NOW(), '2024-01-15'),
('GPS-KRB-017', 'Tracker Unit 17', 17, '0300-1000017', 'v2.2.0', 63, 96, 'active', NOW(), '2024-01-15'),
('GPS-KRB-018', 'Tracker Unit 18', 18, '0300-1000018', 'v2.4.1', 91, 90, 'active', NOW(), '2024-01-15'),
('GPS-KRB-019', 'Tracker Unit 19', 19, '0300-1000019', 'v2.3.8', 70, 90, 'active', NOW(), '2024-01-15'),
('GPS-KRB-020', 'Tracker Unit 20', 20, '0300-1000020', 'v2.2.0', 15, 30, 'faulty', DATE_SUB(NOW(), INTERVAL 2 DAY), '2024-01-15'),
('GPS-KRB-021', 'Tracker Unit 21', 21, '0300-1000021', 'v2.4.1', 81, 72, 'active', NOW(), '2024-01-15'),
('GPS-KRB-022', 'Tracker Unit 22', 22, '0300-1000022', 'v2.3.8', 61, 66, 'active', NOW(), '2024-01-15'),
('GPS-KRB-023', 'Tracker Unit 23', 23, '0300-1000023', 'v2.2.0', 97, 87, 'active', NOW(), '2024-01-15'),
('GPS-KRB-024', 'Tracker Unit 24', 24, '0300-1000024', 'v2.4.1', 77, 87, 'active', NOW(), '2024-01-15'),
('GPS-KRB-025', 'Tracker Unit 25', 25, '0300-1000025', 'v2.3.8', 81, 89, 'active', NOW(), '2024-01-15'),
('GPS-KRB-026', 'Tracker Unit 26', 26, '0300-1000026', 'v2.2.0', 58, 66, 'active', NOW(), '2024-01-15'),
('GPS-KRB-027', 'Tracker Unit 27', 27, '0300-1000027', 'v2.4.1', 58, 85, 'active', NOW(), '2024-01-15'),
('GPS-KRB-028', 'Tracker Unit 28', 28, '0300-1000028', 'v2.3.8', 76, 66, 'active', NOW(), '2024-01-15'),
('GPS-KRB-029', 'Tracker Unit 29', 29, '0300-1000029', 'v2.2.0', 70, 72, 'active', NOW(), '2024-01-15'),
('GPS-KRB-030', 'Tracker Unit 30', 30, '0300-1000030', 'v2.4.1', 15, 30, 'faulty', DATE_SUB(NOW(), INTERVAL 2 DAY), '2024-01-15'),
('GPS-KRB-031', 'Tracker Unit 31', 31, '0300-1000031', 'v2.4.1', 88, 90, 'active', NOW(), CURDATE());

-- Sample Maintenance Records
INSERT INTO maintenance (bus_id, type, description, cost, mechanic_name, scheduled_date, status) VALUES
(10, 'routine',    'Oil change + filter replacement',    3500.00, 'Usman Mechanic',  CURDATE(),                           'scheduled'),
(20, 'inspection', 'Annual safety inspection',            1500.00, 'Tariq Workshop',  DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'scheduled'),
(30, 'repair',     'Brake pad replacement',               8000.00, 'Usman Mechanic',  DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'completed'),
(5,  'routine',    'Tyre rotation + pressure check',      2000.00, 'Tariq Workshop',  DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'completed'),
(15, 'repair',     'Engine overhaul',                     45000.00, 'Expert Motors',  DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'in_progress');

-- Sample System Logs
INSERT INTO system_logs (user_type, user_id, user_name, action, module, ip_address, level) VALUES
('admin', 1, 'Super Admin', 'Admin logged in',          'Auth',     '127.0.0.1', 'info'),
('admin', 1, 'Super Admin', 'Added new bus KRB-030',    'Buses',    '127.0.0.1', 'info'),
('admin', 1, 'Super Admin', 'Updated route R-01',       'Routes',   '127.0.0.1', 'info'),
('admin', 1, 'Super Admin', 'Deleted booking BK-001',   'Bookings', '127.0.0.1', 'warning'),
('user',  1, 'Test User',   'User registered',          'Auth',     '127.0.0.1', 'info');

-- Sample Notifications (broadcast, user_id NULL so every user sees them)
INSERT INTO notifications (user_id, title, message, type, notif_type, channel, is_read, created_at) VALUES
(NULL, 'Welcome to KarachiRedBus!',        'Your account is ready. Book your first ticket today.',                                    'success', 'announcement',       'web', 0, NOW() - INTERVAL 2 MINUTE),
(NULL, 'Bus KRB-001 Arriving Soon',         'Bus KRB-001 on Route R-01 will arrive at Saddar in approx. 5 minutes.',                  'info',    'bus_arriving',       'web', 0, NOW() - INTERVAL 15 MINUTE),
(NULL, 'Route R-03 Updated',                'Route R-03 (Clifton - Korangi) has a new stop at Sea View. Check the routes page.',      'warning', 'route_updated',      'web', 0, NOW() - INTERVAL 1 HOUR),
(NULL, 'Bus KRB-002 Delayed',               'Bus KRB-002 on Route R-02 is delayed by 20 minutes due to traffic near Numaish.',        'warning', 'bus_delayed',        'web', 0, NOW() - INTERVAL 3 HOUR),
(NULL, 'Bus KRB-003 Reached Destination',   'Bus KRB-003 has safely reached Korangi Terminal. Thank you for travelling with us.',     'success', 'bus_arrived',        'web', 1, NOW() - INTERVAL 5 HOUR),
(NULL, 'Eid Special Service Announcement',  'Extra buses will operate on all routes during Eid holidays. Book now!',                  'info',    'announcement',       'web', 1, NOW() - INTERVAL 1 DAY),
(NULL, 'New Route Launched: R-11',          'A new route from Saima Tower to Tower Kharadar is now live. Book your seat now!',        'success', 'announcement',       'web', 0, NOW());

-- Route Stops (waypoints per route, interpolated between the two endpoint stations)
INSERT INTO route_stops (route_id, stop_name, stop_order, latitude, longitude, distance_km) VALUES
(1, 'Saddar Bus Stop', 1, 24.85530000, 67.01040000, 0.0),
(1, 'Saddar Waypoint 1', 2, 24.87736667, 67.03880000, 4.17),
(1, 'Saddar Waypoint 2', 3, 24.89943333, 67.06720000, 8.33),
(1, 'Gulshan-e-Iqbal', 4, 24.92150000, 67.09560000, 12.5),
(2, 'Karachi City Terminal', 1, 24.86070000, 67.00110000, 0.0),
(2, 'City Terminal Waypoint 1', 2, 24.88980000, 67.01240000, 5.0),
(2, 'City Terminal Waypoint 2', 3, 24.91890000, 67.02370000, 10.0),
(2, 'North Nazimabad', 4, 24.94800000, 67.03500000, 15.0),
(3, 'Clifton', 1, 24.81380000, 67.03000000, 0.0),
(3, 'Clifton Waypoint 1', 2, 24.81920000, 67.06000000, 6.0),
(3, 'Clifton Waypoint 2', 3, 24.82460000, 67.09000000, 12.0),
(3, 'Korangi', 4, 24.83000000, 67.12000000, 18.0),
(4, 'Saddar Bus Stop', 1, 24.85530000, 67.01040000, 0.0),
(4, 'Saddar Waypoint 1', 2, 24.86686667, 67.07360000, 7.33),
(4, 'Saddar Waypoint 2', 3, 24.87843333, 67.13680000, 14.67),
(4, 'Malir', 4, 24.89000000, 67.20000000, 22.0),
(5, 'Karachi City Terminal', 1, 24.86070000, 67.00110000, 0.0),
(5, 'City Terminal Waypoint 1', 2, 24.86046667, 67.06073333, 8.33),
(5, 'City Terminal Waypoint 2', 3, 24.86023333, 67.12036667, 16.67),
(5, 'Landhi', 4, 24.86000000, 67.18000000, 25.0),
(6, 'Nazimabad', 1, 24.90500000, 67.03300000, 0.0),
(6, 'Nazimabad Waypoint 1', 2, 24.90933333, 67.06600000, 5.5),
(6, 'Nazimabad Waypoint 2', 3, 24.91366667, 67.09900000, 11.0),
(6, 'Gulistan-e-Jauhar', 4, 24.91800000, 67.13200000, 16.5),
(7, 'Orangi Town', 1, 24.94500000, 66.99500000, 0.0),
(7, 'Orangi Town Waypoint 1', 2, 24.91510000, 67.00013333, 6.33),
(7, 'Orangi Town Waypoint 2', 3, 24.88520000, 67.00526667, 12.67),
(7, 'Saddar Bus Stop', 4, 24.85530000, 67.01040000, 19.0),
(8, 'Tariq Road', 1, 24.86500000, 67.06200000, 0.0),
(8, 'Tariq Road Waypoint 1', 2, 24.84333333, 67.05966667, 3.33),
(8, 'Tariq Road Waypoint 2', 3, 24.82166667, 67.05733333, 6.67),
(8, 'DHA Phase 6', 4, 24.80000000, 67.05500000, 10.0),
(9, 'Karachi City Terminal', 1, 24.86070000, 67.00110000, 0.0),
(9, 'City Terminal Waypoint 1', 2, 24.87406667, 67.05676667, 8.0),
(9, 'City Terminal Waypoint 2', 3, 24.88743333, 67.11243333, 16.0),
(9, 'Jinnah International Airport', 4, 24.90080000, 67.16810000, 24.0),
(10, 'North Nazimabad', 1, 24.94800000, 67.03500000, 0.0),
(10, 'North Nazimabad Waypoint 1', 2, 24.90866667, 67.06333333, 6.67),
(10, 'North Nazimabad Waypoint 2', 3, 24.86933333, 67.09166667, 13.33),
(10, 'Korangi', 4, 24.83000000, 67.12000000, 20.0),
(11, 'Saima Tower', 1, 24.94800000, 67.03500000, 0.0),
(11, 'Saima Tower Waypoint 1', 2, 24.91766667, 67.02166667, 5.67),
(11, 'Saima Tower Waypoint 2', 3, 24.88733333, 67.00833333, 11.33),
(11, 'Tower Kharadar', 4, 24.85700000, 66.99500000, 17.0);

-- Bus Locations (current live position, one row per bus, incl. bus 31)
INSERT INTO bus_locations (bus_id, route_id, latitude, longitude, speed, heading, passengers, status, stop_index) VALUES
(1, 1, 24.8553, 67.0104, 20.7, 315, 14, 'moving', 0),
(2, 2, 24.8607, 67.0011, 27.7, 180, 24, 'moving', 0),
(3, 3, 24.8138, 67.03, 22.5, 45, 24, 'moving', 0),
(4, 4, 24.8553, 67.0104, 39.2, 45, 11, 'moving', 0),
(5, 5, 24.8607, 67.0011, 34.6, 0, 12, 'moving', 0),
(6, 6, 24.905, 67.033, 42.8, 135, 15, 'moving', 0),
(7, 7, 24.945, 66.995, 27.2, 315, 16, 'moving', 0),
(8, 8, 24.865, 67.062, 40.9, 0, 15, 'moving', 0),
(9, 9, 24.8607, 67.0011, 26.4, 270, 18, 'moving', 0),
(10, 10, 24.948, 67.035, 0.0, 315, 0, 'idle', 0),
(11, 1, 24.8553, 67.0104, 23.6, 315, 14, 'moving', 0),
(12, 2, 24.8607, 67.0011, 20.7, 135, 40, 'moving', 0),
(13, 3, 24.8138, 67.03, 16.8, 0, 33, 'moving', 0),
(14, 4, 24.8553, 67.0104, 24.4, 0, 28, 'moving', 0),
(15, 5, 24.8607, 67.0011, 29.3, 90, 11, 'moving', 0),
(16, 6, 24.905, 67.033, 43.8, 45, 37, 'moving', 0),
(17, 7, 24.945, 66.995, 20.6, 45, 31, 'moving', 0),
(18, 8, 24.865, 67.062, 40.9, 270, 13, 'moving', 0),
(19, 9, 24.8607, 67.0011, 43.2, 135, 28, 'moving', 0),
(20, 10, 24.948, 67.035, 0.0, 0, 0, 'idle', 0),
(21, 1, 24.8553, 67.0104, 33.6, 270, 31, 'moving', 0),
(22, 2, 24.8607, 67.0011, 32.5, 225, 39, 'moving', 0),
(23, 3, 24.8138, 67.03, 22.8, 225, 17, 'moving', 0),
(24, 4, 24.8553, 67.0104, 23.0, 90, 31, 'moving', 0),
(25, 5, 24.8607, 67.0011, 34.4, 315, 20, 'moving', 0),
(26, 6, 24.905, 67.033, 42.9, 45, 10, 'moving', 0),
(27, 7, 24.945, 66.995, 28.7, 45, 12, 'moving', 0),
(28, 8, 24.865, 67.062, 31.1, 180, 14, 'moving', 0),
(29, 9, 24.8607, 67.0011, 43.0, 45, 38, 'moving', 0),
(30, 10, 24.948, 67.035, 0.0, 135, 0, 'idle', 0),
(31, 11, 24.9480, 67.0350, 0.0, 180, 0, 'idle', 0);

-- Active Trips (first bus on each route currently running, incl. R-11)
INSERT INTO trips (bus_id, route_id, driver_id, status, started_at) VALUES
(1, 1, 1, 'active', NOW()),
(4, 2, 4, 'active', NOW()),
(7, 3, 7, 'active', NOW()),
(10, 4, 10, 'active', NOW()),
(13, 5, 13, 'active', NOW()),
(16, 6, 16, 'active', NOW()),
(19, 7, 19, 'active', NOW()),
(22, 8, 22, 'active', NOW()),
(25, 9, 25, 'active', NOW()),
(28, 10, 28, 'active', NOW()),
(31, 11, 31, 'active', NOW());

-- Active driver assignment for KRB-031 / DRV-031
INSERT INTO driver_assignments (driver_id, bus_id, route_id, status) VALUES
(31, 31, 11, 'active');

-- Tracking tokens for every bus that currently has a driver assigned
INSERT INTO driver_tracking_tokens (driver_id, bus_id, token, status, expires_at)
SELECT
    b.driver_id,
    b.id,
    SHA2(CONCAT(b.id, b.driver_id, RAND(), NOW()), 256),
    'active',
    DATE_ADD(NOW(), INTERVAL 30 DAY)
FROM buses b
WHERE b.driver_id IS NOT NULL
  AND b.status IN ('active','on_route');

-- ============================================================
-- END OF FILE
-- ============================================================
