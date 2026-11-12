-- ============================================================
-- KarachiRedBus — Bus Management Migration
-- Run once in phpMyAdmin: SQL tab → paste → Go
-- Safe to run multiple times (uses IF NOT EXISTS / IGNORE)
-- ============================================================

ALTER TABLE buses
    ADD COLUMN IF NOT EXISTS bus_name VARCHAR(100) NOT NULL DEFAULT '' AFTER bus_number,
    ADD COLUMN IF NOT EXISTS bus_type ENUM('AC','Non-AC') NOT NULL DEFAULT 'Non-AC' AFTER bus_name;

-- Back-fill bus_type from the existing `ac` flag so no data is lost
UPDATE buses SET bus_type = IF(ac = 1, 'AC', 'Non-AC') WHERE bus_type = 'Non-AC';

-- Back-fill bus_name from bus_number for existing rows that have no name yet
UPDATE buses SET bus_name = CONCAT('Bus ', bus_number) WHERE bus_name = '';
