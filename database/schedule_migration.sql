-- ============================================================
-- KarachiRedBus — Schedule Migration
-- Run ONCE in phpMyAdmin → SQL tab
-- Safe to run multiple times (uses IF NOT EXISTS / ALTER IGNORE)
-- ============================================================

-- 1. Add arrival_time column to bookings (safe if already exists)
ALTER TABLE bookings
    ADD COLUMN IF NOT EXISTS arrival_time TIME DEFAULT NULL AFTER departure_time;

-- 2. Done — no extra settings table needed.
--    Schedule is hardcoded in includes/schedule.php:
--      Start : 07:00 AM
--      End   : 10:00 PM
--      Every : 30 minutes
-- ============================================================
