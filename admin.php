<?php
session_start();
require 'config.php';

// Proteksi: hanya admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

$message = "";
$message_type = "";

// --- Handle POST Actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. Ubah role user
    if ($action === 'change_role') {
        $target_id   = (int)$_POST['target_id'];
        $target_role = $_POST['target_role'];
        $allowed_roles = ['admin', 'moderator', 'vip', 'user'];

        if (!in_array($target_role, $allowed_roles)) {
            $message = "Role tidak valid!";
            $message_type = "error";
        } elseif ($target_id === $_SESSION['user_id']) {
            $message = "Tidak bisa mengubah role diri sendiri!";
            $message_type = "error";
        } else {
            $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$target_role, $target_id]);
            $message = "Role user berhasil diubah.";
            $message_type = "success";
        }
    }

    // 2. Tambah/kurangi koin user
    if ($action === 'adjust_coins') {
        $target_id = (int)$_POST['target_id'];
        $amount    = (int)$_POST['amount'];

        if ($amount === 0) {
            $message = "Jumlah koin tidak boleh 0.";
            $message_type = "error";
        } else {
            // Pastikan koin tidak negatif
            $pdo->prepare("UPDATE users SET coin = GREATEST(0, coin + ?) WHERE id = ?")->execute([$amount, $target_id]);
            $message = "Koin user berhasil disesuaikan (" . ($amount > 0 ? "+$amount" : "$amount") . ").";
            $message_type = "success";
        }
    }

    // 3. Reset password user
    if ($action === 'reset_password') {
        $target_id    = (int)$_POST['target_id'];
        $new_password = $_POST['new_password'] ?? '';

        if (strlen($new_password) < 6) {
            $message = "Password baru minimal 6 karakter!";
            $message_type = "error";
        } else {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hashed, $target_id]);
            $message = "Password user berhasil direset.";
            $message_type = "success";
        }
    }

    // 4. Hapus user
    if ($action === 'delete_user') {
        $target_id = (int)$_POST['target_id'];
        if ($target_id === $_SESSION['user_id']) {
            $message = "Tidak bisa menghapus akun sendiri!";
            $message_type = "error";
        } else {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$target_id]);
            $message = "User berhasil dihapus.";
            $message_type = "success";
        }
    }

    // 5. Buat akun baru (by admin)
    if ($action === 'create_user') {
        $new_username = trim($_POST['new_username']);
        $new_email    = trim($_POST['new_email']);
        $new_password = $_POST['new_password'];
        $new_role     = $_POST['new_role'];
        $new_coins    = max(0, (int)$_POST['new_coins']);
        $allowed_roles = ['admin', 'moderator', 'vip', 'user'];

        if (empty($new_username) || empty($new_email) || strlen($new_password) < 6) {
            $message = "Data tidak lengkap atau password kurang dari 6 karakter.";
            $message_type = "error";
        } elseif (!in_array($new_role, $allowed_roles)) {
            $message = "Role tidak valid.";
            $message_type = "error";
        } else {
            // Cek duplikat
            $check = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $check->execute([$new_username, $new_email]);
            if ($check->fetch()) {
                $message = "Username atau email sudah digunakan.";
                $message_type = "error";
            } else {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO users (username, email, password_hash, role, coin) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$new_username, $new_email, $hashed, $new_role, $new_coins]);
                $message = "Akun baru berhasil dibuat.";
                $message_type = "success";
            }
        }
    }
}

// --- Ambil semua user ---
$search = trim($_GET['search'] ?? '');
$roleFilter = $_GET['role'] ?? '';

$query = "SELECT id, username, email, coin, role, streak, created_at FROM users WHERE 1=1";
$params = [];

if ($search !== '') {
    $query .= " AND (username LIKE ? OR email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($roleFilter !== '') {
    $query .= " AND role = ?";
    $params[] = $roleFilter;
}
$query .= " ORDER BY id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll();

// --- Statistik ---
$stats = $pdo->query("
    SELECT 
        COUNT(*) AS total_users,
        SUM(coin) AS total_coins,
        SUM(CASE WHEN role='admin' THEN 1 ELSE 0 END) AS total_admins,
        SUM(CASE WHEN role='moderator' THEN 1 ELSE 0 END) AS total_mods,
        SUM(CASE WHEN role='vip' THEN 1 ELSE 0 END) AS total_vips
    FROM users
")->fetch();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Gacha Hub</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { display: block; min-height: 100vh; }

        .admin-container {
            max-width: 1200px;
            margin: 32px auto;
            padding: 0 16px 40px;
        }

        .admin-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 28px;
        }

        .admin-header h1 { color: #f8fafc; font-size: 22px; }

        /* Stats Row */
        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 14px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 16px;
            text-align: center;
        }

        .stat-card .stat-value { font-size: 28px; font-weight: bold; color: #38bdf8; }
        .stat-card .stat-label { font-size: 12px; color: #94a3b8; margin-top: 4px; text-transform: uppercase; }

        /* Panel sections */
        .panel-section {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 24px;
        }

        .panel-section h3 {
            color: #38bdf8;
            font-size: 15px;
            text-transform: uppercase;
            letter-spacing: .5px;
            margin-bottom: 16px;
        }

        /* Table */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .data-table th {
            background: #0f172a;
            padding: 10px 12px;
            color: #94a3b8;
            font-weight: 600;
            text-align: left;
            white-space: nowrap;
        }

        .data-table td {
            padding: 10px 12px;
            border-top: 1px solid #334155;
            vertical-align: middle;
        }

        .data-table tr:hover td { background: rgba(255,255,255,0.03); }

        .role-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .role-admin     { background:#ef4444; color:#fff; }
        .role-moderator { background:#f59e0b; color:#0f172a; }
        .role-vip       { background:#a855f7; color:#fff; }
        .role-user      { background:#334155; color:#94a3b8; }

        /* Forms inline */
        .action-form {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .action-form select, .action-form input[type="text"],
        .action-form input[type="number"], .action-form input[type="password"] {
            width: auto;
            padding: 5px 8px;
            font-size: 13px;
        }

        .btn-sm {
            width: auto;
            padding: 5px 12px;
            font-size: 13px;
            margin-top: 0;
            border-radius: 6px;
        }

        .btn-danger { background: #ef4444; }
        .btn-danger:hover { background: #dc2626; }
        .btn-warning { background: #f59e0b; color: #0f172a; }
        .btn-warning:hover { background: #d97706; }
        .btn-success { background: #22c55e; color: #0f172a; }
        .btn-success:hover { background: #16a34a; }

        /* Search/filter bar */
        .filter-bar {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .filter-bar input[type="text"],
        .filter-bar select {
            width: auto;
            padding: 7px 12px;
            font-size: 14px;
            flex: 1;
            min-width: 140px;
        }

        /* Collapsible modal-like sections */
        details summary {
            cursor: pointer;
            color: #38bdf8;
            font-weight: bold;
            padding: 8px 0;
            user-select: none;
        }

        details[open] summary { margin-bottom: 12px; }

        /* Create user form */
        .create-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
        }

        .form-group-inline { display: flex; flex-direction: column; gap: 4px; }
        .form-group-inline label { font-size: 12px; color: #94a3b8; }
        .form-group-inline input, .form-group-inline select {
            padding: 7px 10px;
            font-size: 14px;
            background: #0f172a;
            border: 1px solid #475569;
            border-radius: 6px;
            color: white;
            width: 100%;
        }

        .table-scroll { overflow-x: auto; }

        @media (max-width: 600px) {
            .admin-header { flex-direction: column; align-items: flex-start; }
        }
    </style>
</head>
<body>
<div class="admin-container">
    <div class="admin-header">
        <h1>⚙️ Admin Panel</h1>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="moderator.php" style="color:#f59e0b; font-size:14px; align-self:center;">🛡️ Moderator Panel</a>
            <a href="dashboard.php" style="color:#38bdf8; font-size:14px; align-self:center;">← Dashboard</a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert-<?= $message_type === 'success' ? 'success' : 'error' ?>" style="margin-bottom:20px;">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-value"><?= $stats['total_users'] ?></div>
            <div class="stat-label">Total Users</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= number_format($stats['total_coins']) ?></div>
            <div class="stat-label">Total Koin</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= $stats['total_admins'] ?></div>
            <div class="stat-label">Admin</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= $stats['total_mods'] ?></div>
            <div class="stat-label">Moderator</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= $stats['total_vips'] ?></div>
            <div class="stat-label">VIP</div>
        </div>
    </div>

    <!-- Create User -->
    <div class="panel-section">
        <details>
            <summary>➕ Buat Akun User Baru</summary>
            <form method="POST" action="">
                <input type="hidden" name="action" value="create_user">
                <div class="create-grid">
                    <div class="form-group-inline">
                        <label>Username</label>
                        <input type="text" name="new_username" required placeholder="username">
                    </div>
                    <div class="form-group-inline">
                        <label>Email</label>
                        <input type="text" name="new_email" required placeholder="email@example.com">
                    </div>
                    <div class="form-group-inline">
                        <label>Password (min 6 karakter)</label>
                        <input type="password" name="new_password" required placeholder="password">
                    </div>
                    <div class="form-group-inline">
                        <label>Role</label>
                        <select name="new_role">
                            <option value="user">User</option>
                            <option value="vip">VIP</option>
                            <option value="moderator">Moderator</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="form-group-inline">
                        <label>Koin Awal</label>
                        <input type="number" name="new_coins" value="0" min="0">
                    </div>
                </div>
                <button type="submit" class="btn-sm btn-success" style="margin-top:14px;">Buat Akun</button>
            </form>
        </details>
    </div>

    <!-- User Table -->
    <div class="panel-section">
        <h3>👥 Manajemen User</h3>

        <!-- Filter -->
        <form method="GET" action="">
            <div class="filter-bar">
                <input type="text" name="search" placeholder="🔍 Cari username / email..." value="<?= htmlspecialchars($search) ?>">
                <select name="role">
                    <option value="">Semua Role</option>
                    <option value="admin"     <?= $roleFilter==='admin'?'selected':'' ?>>Admin</option>
                    <option value="moderator" <?= $roleFilter==='moderator'?'selected':'' ?>>Moderator</option>
                    <option value="vip"       <?= $roleFilter==='vip'?'selected':'' ?>>VIP</option>
                    <option value="user"      <?= $roleFilter==='user'?'selected':'' ?>>User</option>
                </select>
                <button type="submit" class="btn-sm" style="flex:0;">Filter</button>
                <a href="admin.php" class="btn-sm" style="background:#334155;text-align:center;padding:5px 12px;">Reset</a>
            </div>
        </form>

        <p style="font-size:13px; color:#64748b; margin-bottom:12px;">
            Menampilkan <?= count($users) ?> user
            <?= $search ? "untuk pencarian \"" . htmlspecialchars($search) . "\"" : "" ?>
        </p>

        <div class="table-scroll">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Koin</th>
                    <th>Role</th>
                    <th>Streak</th>
                    <th>Dibuat</th>
                    <th>Ubah Role</th>
                    <th>Koin ±</th>
                    <th>Reset PW</th>
                    <th>Hapus</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= $u['id'] ?></td>
                    <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td>💰 <?= number_format($u['coin']) ?></td>
                    <td><span class="role-badge role-<?= $u['role'] ?>"><?= $u['role'] ?></span></td>
                    <td>🔥 <?= $u['streak'] ?></td>
                    <td><?= date('d/m/y', strtotime($u['created_at'])) ?></td>

                    <!-- Ubah Role -->
                    <td>
                        <?php if ($u['id'] !== $_SESSION['user_id']): ?>
                        <form method="POST" class="action-form">
                            <input type="hidden" name="action" value="change_role">
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <select name="target_role">
                                <?php foreach (['user','vip','moderator','admin'] as $r): ?>
                                    <option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= ucfirst($r) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn-sm btn-warning">Set</button>
                        </form>
                        <?php else: ?>
                            <span style="color:#64748b;font-size:13px;">Diri sendiri</span>
                        <?php endif; ?>
                    </td>

                    <!-- Koin Adjust -->
                    <td>
                        <form method="POST" class="action-form">
                            <input type="hidden" name="action" value="adjust_coins">
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <input type="number" name="amount" placeholder="±koin" style="width:80px;">
                            <button class="btn-sm btn-success">OK</button>
                        </form>
                    </td>

                    <!-- Reset Password -->
                    <td>
                        <form method="POST" class="action-form">
                            <input type="hidden" name="action" value="reset_password">
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <input type="password" name="new_password" placeholder="new pw" style="width:90px;">
                            <button class="btn-sm btn-warning">Reset</button>
                        </form>
                    </td>

                    <!-- Hapus -->
                    <td>
                        <?php if ($u['id'] !== $_SESSION['user_id']): ?>
                        <form method="POST" onsubmit="return confirm('Yakin hapus user <?= addslashes($u['username']) ?>?')">
                            <input type="hidden" name="action" value="delete_user">
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <button class="btn-sm btn-danger">Hapus</button>
                        </form>
                        <?php else: ?>
                            <span style="color:#64748b;font-size:13px;">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
</body>
</html>
