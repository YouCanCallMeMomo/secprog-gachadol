# 📋 Dokumentasi Update — Gacha Hub
> **Tanggal Update:** 29 November 2026  
> **Dikerjakan oleh:** Antigravity AI  

---

## 📌 Ringkasan

Proyek ini adalah web game gacha berbasis PHP + MySQL (PDO). Versi awal sudah memiliki: login, register, daily reward, game Harta Karun, dan game Plinko.

**Update ini menambahkan:**
1. 🎡 Game Spin Wheel
2. ⚙️ Admin Panel (lengkap)
3. 🛡️ Moderator Panel
4. 🃏 Game Blackjack (Poker)
5. 🗃️ Update skema database

---

## 🗂️ Struktur File Proyek

```
secprog-gachadol-main/
├── asset/
│   └── loader-pinwheel.svg      (tidak diubah)
├── config.php                   (tidak diubah)
├── database.sql                 ⚠️ DIUBAH
├── dashboard.php                ⚠️ DIUBAH
├── index.php                    (tidak diubah)
├── login.php                    (tidak diubah)
├── logout.php                   (tidak diubah)
├── register.php                 (tidak diubah)
├── style.css                    (tidak diubah)
├── gacha.php                    (tidak diubah)
├── claim_daily.php              (tidak diubah)
├── game_harta_karun.php         (tidak diubah)
├── game_plinko.php              (tidak diubah)
├── game_spin_wheel.php          ✅ BARU DITAMBAHKAN
├── admin.php                    ✅ BARU DITAMBAHKAN
├── moderator.php                ✅ BARU DITAMBAHKAN
├── game_poker.php               ✅ BARU DITAMBAHKAN
└── DOKUMENTASI.md               ✅ BARU DITAMBAHKAN
```

---

## ✅ File yang DITAMBAHKAN

### 1. `game_spin_wheel.php` — 🎡 Game Spin Wheel
**Fungsi:** Game roda putar berhadiah dengan animasi canvas HTML5.

**Fitur:**
- Roda dengan **8 segmen hadiah** berwarna berbeda, digambar via Canvas API
- Sistem **bobot/probabilitas** (weighted random) di server-side PHP — tidak bisa di-cheat dari client
- Biaya spin: **10 koin** per putaran
- Animasi spin halus dengan easing (ease-out quartic, 5 detik)
- Popup hasil setelah animasi selesai
- Tabel hadiah + peluang ditampilkan di halaman

**Daftar Hadiah & Peluang:**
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

**Alur Teknis:**
1. User klik "PUTAR" → AJAX POST ke `game_spin_wheel.php` dengan `action=spin`
2. Server: validasi koin, potong 10 koin, RNG berbobot, tambah hadiah, return JSON
3. Client: animasi roda berputar ke segmen yang menang, tampilkan popup

**Keamanan:** RNG sepenuhnya di server, angle roda hanya untuk animasi visual.

---

### 2. `admin.php` — ⚙️ Admin Panel
**Fungsi:** Panel pengelola penuh, hanya bisa diakses role `admin`.

**Fitur:**
- 📊 **Statistik ringkasan**: total user, total koin, jumlah per role
- ➕ **Buat akun user baru** langsung dari panel
- 🔍 **Filter & cari** user berdasarkan nama/email/role
- **Manajemen per user:**
  - Ubah role (user/vip/moderator/admin)
  - Tambah/kurangi koin (nilai bisa negatif untuk pengurangan)
  - Reset password user
  - Hapus user (dengan konfirmasi)

**Keamanan:**
- Redirect ke `dashboard.php` jika bukan admin
- Tidak bisa ubah role / hapus akun sendiri
- Input divalidasi di server
- Password di-hash dengan `password_hash()`

---

### 3. `moderator.php` — 🛡️ Moderator Panel
**Fungsi:** Panel moderasi terbatas untuk role `moderator` dan `admin`.

**Fitur:**
- 📊 **Statistik**: total user yang bisa dikelola, rata-rata koin, jumlah streak aktif (≥7 hari)
- 🔍 **Filter & cari** user
- **Aksi moderasi:**
  - Ubah role user (moderator hanya bisa antara `user` ↔ `vip`)
  - Tambah/kurangi koin user biasa
  - Reset streak user (sebagai penalti)

**Perbedaan izin Moderator vs Admin:**

| Fitur | Moderator | Admin |
|---|---|---|
| Lihat semua role | ❌ (hanya user & vip) | ✅ |
| Ubah role ke admin/mod | ❌ | ✅ |
| Edit koin admin/mod | ❌ | ✅ |
| Reset streak | ✅ (user & vip saja) | ✅ |
| Hapus user | ❌ | ✅ |
| Reset password | ❌ | ✅ |
| Buat akun baru | ❌ | ✅ |

---

### 4. `game_poker.php` — 🃏 Game Blackjack (Poker)
**Fungsi:** Game kartu Blackjack dengan UI meja hijau interaktif.

**Fitur:**
- 5 pilihan taruhan via chip: 5, 10, 25, 50, 100 koin
- **Kartu ditampilkan visual** (suit + rank dengan warna merah/hitam)
- Animasi deal kartu (CSS keyframe)
- Tombol **Hit** (ambil kartu), **Stand** (berhenti & dealer bermain)
- Kartu dealer kedua disembunyikan sampai giliran dealer
- Dealer auto-draw sampai total ≥ 17
- Deteksi **Blackjack natural** (payout 2.5×)
- Banner hasil: Menang / Kalah / Bust / Seri / Blackjack
- State game disimpan di session PHP (tidak bisa dimanipulasi client)

**Aturan Payout:**
| Hasil | Payout |
|---|---|
| Blackjack (21 dari 2 kartu) | 2.5× taruhan |
| Menang biasa | 2× taruhan |
| Seri / Push | Taruhan kembali |
| Kalah / Bust | Taruhan hangus |

**Alur Teknis:**
1. Pilih chip taruhan → klik "Deal"
2. AJAX POST `action=new_game` → server buat deck baru, deal 4 kartu, simpan ke session
3. Klik "Hit" → `action=hit` → server deal 1 kartu ke player
4. Klik "Stand" / otomatis pada 21 → `action=stand` → dealer bermain, hitung hasil, update koin

---

## ⚠️ File yang DIUBAH

### `database.sql`
**Perubahan:** Tambah kolom `total_spent INT DEFAULT 0`

**Alasan:** Kolom ini sudah digunakan oleh `game_harta_karun.php` (ada di UPDATE query-nya) namun belum ada di skema database awal. Kolom ini dibutuhkan untuk:
- Tracking total koin yang sudah dihabiskan user
- Sistem upgrade otomatis ke VIP saat `total_spent >= 5000`

**Query untuk database yang sudah ada (tidak perlu drop tabel):**
```sql
ALTER TABLE users ADD COLUMN IF NOT EXISTS total_spent INT DEFAULT 0;
```

---

### `dashboard.php`
**Perubahan 1:** Link "Spin Wheel (Segera Hadir)" → link aktif + tambah link Blackjack

```diff
- <li><a href="game_spin_wheel.php">🎡 Game Spin Wheel (Segera Hadir)</a></li>
+ <li><a href="game_spin_wheel.php">🎡 Game Spin Wheel</a></li>
+ <li><a href="game_poker.php">🃏 Game Blackjack (Poker)</a></li>
```

**Perubahan 2:** Panel Staf — pisahkan link Admin & Moderator (sebelumnya moderator diarahkan ke `admin.php` yang kini hanya untuk admin)

```diff
- <li><a href="admin.php">⚙️ Masuk ke Panel Pengelola</a></li>
+ <?php if ($user['role'] === 'admin'): ?>
+   <li><a href="admin.php">⚙️ Admin Panel</a></li>
+ <?php endif; ?>
+ <li><a href="moderator.php">🛡️ Moderator Panel</a></li>
```

---

## ❌ File yang DIHAPUS
Tidak ada file yang dihapus.

---

## 🗃️ Update Database

Sebelum menjalankan proyek, jalankan salah satu opsi ini di phpMyAdmin atau MySQL CLI:

### Opsi A — Fresh Install (database belum ada)
```sql
SOURCE database.sql;
```
Atau paste isi `database.sql` ke phpMyAdmin → tab SQL → Go.

### Opsi B — Database sudah ada (tambah kolom baru saja)
```sql
USE secprog_webgacha;
ALTER TABLE users ADD COLUMN IF NOT EXISTS total_spent INT DEFAULT 0;
```

---

## 🔐 Ringkasan Keamanan

| Aspek | Implementasi |
|---|---|
| Autentikasi | Session PHP + `password_verify()` |
| Otorisasi panel | Cek `$_SESSION['role']` di setiap file |
| Output user | `htmlspecialchars()` di semua output |
| Input numerik | Cast ke `(int)` |
| Kueri database | PDO prepared statements (anti SQL injection) |
| RNG game | Server-side, tidak bisa dimanipulasi client |
| State game Poker | Disimpan di `$_SESSION`, tidak dipercaya dari POST body |

---

## 🚀 Cara Setup & Jalankan

1. Install **XAMPP** / Laragon / WAMP
2. Taruh folder `secprog-gachadol-main` di `htdocs/`
3. Import database lewat **phpMyAdmin**:
   - New database → nama `secprog_webgacha`
   - Tab SQL → paste isi `database.sql` → Go
4. Edit `config.php` sesuai kredensial MySQL kamu
5. Buka browser: `http://localhost/secprog-gachadol-main/`
6. Register akun, lalu ubah role ke `admin` manual di phpMyAdmin jika perlu

---

## 📁 Tabel Lengkap Semua File

| File | Status | Keterangan |
|---|---|---|
| `asset/loader-pinwheel.svg` | Tidak diubah | Aset SVG loader |
| `config.php` | Tidak diubah | Koneksi database PDO |
| `database.sql` | ⚠️ Diubah | +kolom `total_spent` |
| `index.php` | Tidak diubah | Redirect ke login |
| `login.php` | Tidak diubah | Halaman login |
| `logout.php` | Tidak diubah | Hapus session, redirect |
| `register.php` | Tidak diubah | Halaman register |
| `style.css` | Tidak diubah | CSS global (dark theme) |
| `gacha.php` | Tidak diubah | Endpoint gacha lama |
| `claim_daily.php` | Tidak diubah | Claim daily reward & streak |
| `game_harta_karun.php` | Tidak diubah | Game tebak harta karun |
| `game_plinko.php` | Tidak diubah | Game Plinko canvas |
| `dashboard.php` | ⚠️ Diubah | +link game baru, pisah panel staf |
| `game_spin_wheel.php` | ✅ Baru | Game Spin Wheel canvas |
| `admin.php` | ✅ Baru | Admin panel lengkap |
| `moderator.php` | ✅ Baru | Moderator panel terbatas |
| `game_poker.php` | ✅ Baru | Game Blackjack (Poker) |
| `DOKUMENTASI.md` | ✅ Baru | Dokumentasi ini |
