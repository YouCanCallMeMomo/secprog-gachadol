# 🎮 Gacha Hub

> Web game gacha berbasis PHP + MySQL dengan sistem koin, daily reward, dan berbagai mini-game seru.

![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white)
![HTML5](https://img.shields.io/badge/HTML5-Canvas-E34F26?style=flat-square&logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-Dark_Theme-1572B6?style=flat-square&logo=css3&logoColor=white)

---

## 📸 Fitur Utama

| Fitur | Deskripsi |
|---|---|
| 🔐 Autentikasi | Register, Login, Logout dengan session PHP |
| 💰 Sistem Koin | Mata uang dalam game untuk bermain |
| 🎁 Daily Reward | Klaim hadiah harian + sistem streak |
| 🎡 Spin Wheel | Putar roda berhadiah (8 segmen, weighted RNG) |
| 🏴‍☠️ Harta Karun | Tebak kotak 4×4, cari harta atau bom |
| 🔵 Plinko | Jatuhkan bola lewat pasak, raih multiplier |
| 🃏 Blackjack | Game kartu Blackjack lengkap dengan visual |
| ⚙️ Admin Panel | Kelola semua user, koin, role, password |
| 🛡️ Moderator Panel | Kelola user biasa & VIP secara terbatas |

---

## 🗂️ Struktur Proyek

```
secprog-gachadol/
├── 📄 index.php              # Redirect ke login
├── 📄 login.php              # Halaman login
├── 📄 register.php           # Halaman register
├── 📄 logout.php             # Hapus session
├── 📄 dashboard.php          # Dashboard utama user
├── 📄 claim_daily.php        # Klaim daily reward & streak
│
├── 🎮 game_spin_wheel.php    # Game Spin Wheel (Canvas)
├── 🎮 game_harta_karun.php   # Game Tebak Harta Karun
├── 🎮 game_plinko.php        # Game Plinko (Canvas Physics)
├── 🎮 game_poker.php         # Game Blackjack / Poker
├── 🎮 gacha.php              # Endpoint gacha
│
├── 👑 admin.php              # Admin Panel (role: admin)
├── 🛡️ moderator.php          # Moderator Panel (role: mod/admin)
│
├── ⚙️ config.php             # Koneksi database PDO
├── 🗃️ database.sql           # Skema database
├── 🎨 style.css              # CSS global (dark theme)
└── 📋 DOKUMENTASI.md         # Log perubahan & dokumentasi teknis
```

---

## 🚀 Cara Install & Jalankan

### Prerequisites
- **XAMPP** / Laragon / WAMP (PHP 8.x + MySQL/MariaDB)
- Browser modern

### Langkah-langkah

**1. Clone repo ini**
```bash
git clone https://github.com/YouCanCallMeMomo/secprog-gachadol.git
```

**2. Taruh di folder htdocs**
```
C:/xampp/htdocs/secprog-gachadol/
```

**3. Import database**
- Buka **phpMyAdmin** → `http://localhost/phpmyadmin`
- Buat database baru: `secprog_webgacha`
- Klik tab **SQL** → paste isi `database.sql` → klik **Go**

**4. Konfigurasi koneksi**

Edit file `config.php`:
```php
$host   = 'localhost';
$dbname = 'secprog_webgacha';
$user   = 'root';        // sesuaikan
$pass   = '';            // sesuaikan
```

**5. Jalankan**
- Buka browser: `http://localhost/secprog-gachadol/`
- Register akun baru
- Untuk akun **admin**, ubah role secara manual di phpMyAdmin:
  ```sql
  UPDATE users SET role = 'admin' WHERE username = 'namaKamu';
  ```

---

## 🎮 Panduan Game

### 🎁 Daily Reward
- Klaim 1× sehari untuk mendapat koin bonus
- Streak harian meningkatkan bonus: `25 + (streak × 2)` koin
- Lewat 1 hari tanpa klaim → streak reset

### 🎡 Spin Wheel
- Biaya: **10 koin** per putaran
- 8 segmen hadiah dengan probabilitas berbeda:

  | Hadiah | Koin | Peluang |
  |---|---|---|
  | 💀 ZONK | 0 | 30% |
  | 🪨 +5 | 5 | 25% |
  | 🥉 +20 | 20 | 20% |
  | 🥈 +50 | 50 | 12% |
  | 🥇 +100 | 100 | 8% |
  | 💎 +250 | 250 | 3% |
  | 🌟 +500 | 500 | 1% |
  | 🎰 JACKPOT | 1000 | 1% |

### 🏴‍☠️ Harta Karun
- Bayar taruhan (1×, 5×, 10×, 25×)
- Pilih 1 dari 16 kotak tersembunyi
- Isi board: 1× jackpot 3×, 1× harta 2×, 10× balik modal, 4× bom

### 🔵 Plinko
- Jatuhkan bola melewati pasak segitiga
- Bola memantul secara acak ke kiri atau kanan di setiap pasak
- Multiplier tertinggi di slot paling pinggir

### 🃏 Blackjack
- Pilih taruhan: 5 / 10 / 25 / 50 / 100 koin
- Capai total 21 tanpa melebihi (Bust)
- **Hit** = ambil kartu, **Stand** = selesai, dealer bermain
- Blackjack natural (21 dari 2 kartu) = **payout 2.5×**

---

## 👑 Sistem Role

| Role | Deskripsi | Akses Panel |
|---|---|---|
| `user` | Member biasa | Dashboard, semua game |
| `vip` | User VIP (total spent ≥ 5000 koin) | Dashboard, semua game |
| `moderator` | Moderator | + Moderator Panel |
| `admin` | Administrator | + Admin Panel + Moderator Panel |

---

## ⚙️ Admin Panel

Akses: `admin.php` (hanya role `admin`)

- 📊 Statistik: total user, total koin, jumlah per role
- ➕ Buat akun user baru
- 🔍 Cari & filter user
- Per user: ubah role, tambah/kurangi koin, reset password, hapus

## 🛡️ Moderator Panel

Akses: `moderator.php` (role `moderator` & `admin`)

- Lihat & kelola **user biasa dan VIP saja**
- Ubah role antara `user` ↔ `vip`
- Tambah/kurangi koin user
- Reset streak user (penalti)

---

## 🔐 Keamanan

- ✅ Session-based authentication
- ✅ Password di-hash dengan `password_hash()` + `password_verify()`
- ✅ PDO Prepared Statements (anti SQL Injection)
- ✅ Output di-escape dengan `htmlspecialchars()` (anti XSS)
- ✅ RNG game sepenuhnya di server (tidak bisa dimanipulasi client)
- ✅ State game Blackjack disimpan di `$_SESSION`
- ✅ Validasi role di setiap halaman sensitif

---

## 🗃️ Skema Database

```sql
CREATE TABLE users (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    username         VARCHAR(50)  NOT NULL UNIQUE,
    email            VARCHAR(100) NOT NULL UNIQUE,
    password_hash    VARCHAR(255) NOT NULL,
    coin             INT DEFAULT 0,
    role             ENUM('admin','moderator','vip','user') DEFAULT 'user',
    streak           INT DEFAULT 0,
    last_daily_claim DATE NULL,
    total_spent      INT DEFAULT 0,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

---

## 👥 Tim

Kelompok **Secure Programming** — MOMOCHAN32

---

## 📄 Lisensi

Project ini dibuat untuk keperluan tugas **Secure Programming**. Bebas digunakan sebagai referensi belajar.
