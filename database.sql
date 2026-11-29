-- ============================================================
-- database.sql - Gacha Hub (Updated)
-- Versi awal: hanya tabel users
-- Update: tambah kolom total_spent untuk tracking VIP + game_poker
-- ============================================================

CREATE DATABASE IF NOT EXISTS secprog_webgacha;
USE secprog_webgacha;

CREATE TABLE IF NOT EXISTS users (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    username         VARCHAR(50)  NOT NULL UNIQUE,
    email            VARCHAR(100) NOT NULL UNIQUE,
    password_hash    VARCHAR(255) NOT NULL,
    coin             INT DEFAULT 0,
    role             ENUM('admin', 'moderator', 'vip', 'user') DEFAULT 'user',
    streak           INT DEFAULT 0,
    last_daily_claim DATE NULL,
    total_spent      INT DEFAULT 0,  -- BARU: total koin yang sudah dihabiskan (untuk sistem VIP)
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- Jalankan query ini jika sudah punya database lama dan
-- hanya perlu menambahkan kolom total_spent:
-- ============================================================
-- ALTER TABLE users ADD COLUMN IF NOT EXISTS total_spent INT DEFAULT 0;
