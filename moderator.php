<?php
session_start();
require 'config.php';

// Proteksi: hanya admin dan moderator
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'moderator'])) {
    header("Location: dashboard.php");
    exit;
}

$is_admin = ($_SESSION['role'] === 'admin');
$message = "";
$message_type = "";

// --- Handle POST Actions (terbatas untuk moderator) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Mod: tambah/kurangi koin user biasa/vip
    if ($action === 'adjust_coins') {
        $target_id = (int)$_POST['target_id'];
        $amount    = (int)$_POST['amount'];

        // Moderator hanya boleh adjust user & vip, bukan admin/mod lain
        $checkRole = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $checkRole->execute([$target_id]);
        $targetUser = $checkRole->fetch();

        if (!$targetUser) {
            $message = "User tidak ditemukan.";
            $message_type = "error";
        } elseif (!$is_admin && in_array($targetUser['role'], ['admin', 'moderator'])) {
            $message = "Moderator tidak bisa mengubah koin admin/moderator lain.";
            $message_type = "error";
        } elseif ($amount === 0) {
            $message = "Jumlah tidak boleh 0.";
            $message_type = "error";
        } else {
            $pdo->prepare("UPDATE users SET coin = GREATEST(0, coin + ?) WHERE id = ?")->execute([$amount, $target_id]);
            $message = "Koin berhasil disesuaikan (" . ($amount > 0 ? "+$amount" : "$amount") . ").";
            $message_type = "success";
        }
    }

    // Mod: ubah role (hanya antara user <-> vip, admin bisa semua)
    if ($action === 'change_role') {
        $target_id   = (int)$_POST['target_id'];
        $target_role = $_POST['target_role'];

        $checkRole = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $checkRole->execute([$target_id]);
        $targetUser = $checkRole->fetch();

        $allowed = $is_admin ? ['admin','moderator','vip','user'] : ['vip','user'];

        if (!$targetUser) {
            $message = "User tidak ditemukan.";
            $message_type = "error";
        } elseif ($target_id === $_SESSION['user_id']) {
            $message = "Tidak bisa mengubah role diri sendiri.";
            $message_type = "error";
        } elseif (!$is_admin && in_array($targetUser['role'], ['admin','moderator'])) {
            $message = "Tidak bisa mengubah role admin/moderator.";
            $message_type = "error";
        } elseif (!in_array($target_role, $allowed)) {
            $message = "Role tidak diizinkan untuk moderator.";
            $message_type = "error";
        } else {
            $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$target_role, $target_id]);
            $message = "Role berhasil diubah.";
            $message_type = "success";
        }
    }

    // Mod: tambah warning/catatan ke user (di-store di session saja karena tidak ada tabel, bisa dikembangkan)
    // Untuk sekarang: reset streak user (sebagai "penalti")
    if ($action === 'reset_streak') {
        $target_id = (int)$_POST['target_id'];

        $checkRole = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $checkRole->execute([$target_id]);
        $targetUser = $checkRole->fetch();

        if (!$targetUser) {
            $message = "User tidak ditemukan.";
            $message_type = "error";
        } elseif (!$is_admin && in_array($targetUser['role'], ['admin','moderator'])) {
            $message = "Tidak bisa mereset streak admin/moderator.";
            $message_type = "error";
        } else {
            $pdo->prepare("UPDATE users SET streak = 0, last_daily_claim = NULL WHERE id = ?")->execute([$target_id]);
            $message = "Streak user berhasil direset.";
            $message_type = "success";
        }
    }
}

// --- Ambil daftar user ---
$search = trim($_GET['search'] ?? '');
$roleFilter = $_GET['role'] ?? '';

$query = "SELECT id, username, email, coin, role, streak, last_daily_claim, created_at FROM users WHERE 1=1";
$params = [];

// Moderator hanya lihat user & vip (kecuali admin)
if (!$is_admin) {
    $query .= " AND role IN ('user','vip')";
}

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

// --- Statistik ringkasan ---
$statsQuery = "SELECT 
    COUNT(*) AS total,
    SUM(coin) AS total_coins,
    AVG(coin) AS avg_coins,
    SUM(CASE WHEN streak >= 7 THEN 1 ELSE 0 END) AS active_streaks
FROM users";
if (!$is_admin) $statsQuery .= " WHERE role IN ('user','vip')";
$stats = $pdo->query($statsQuery)->fetch();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Moderator Panel - Gacha Hub</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { display: block; min-height: 100vh; }

        .mod-container {
            max-width: 1100px;
            margin: 32px auto;
            padding: 0 16px 40px;
        }

        .mod-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }

        .mod-header h1 { color: #f8fafc; font-size: 22px; }

        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 14px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 16px;
            text-align: center;
        }

        .stat-card .stat-value { font-size: 28px; font-weight: bold; color: #f59e0b; }
        .stat-card .stat-label { font-size: 12px; color: #94a3b8; margin-top: 4px; text-transform: uppercase; }

        .panel-section {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 24px;
        }

        .panel-section h3 {
            color: #f59e0b;
            font-size: 15px;
            text-transform: uppercase;
            letter-spacing: .5px;
            margin-bottom: 16px;
        }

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

        .action-form {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .action-form select, .action-form input[type="number"],
        .action-form input[type="text"] {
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

        .btn-danger  { background: #ef4444; }
        .btn-danger:hover { background: #dc2626; }
        .btn-warning { background: #f59e0b; color: #0f172a; }
        .btn-warning:hover { background: #d97706; }
        .btn-success { background: #22c55e; color: #0f172a; }
        .btn-success:hover { background: #16a34a; }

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

        /* Permission note */
        .perm-note {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.3);
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 13px;
            color: #fbbf24;
            margin-bottom: 20px;
        }

        .table-scroll { overflow-x: auto; }

        @media (max-width: 600px) {
            .mod-header { flex-direction: column; align-items: flex-start; }
        }
    </style>
</head>
<body>
<div class="mod-container">
    <div class="mod-header">
        <h1>🛡️ Moderator Panel</h1>
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center;">
            <?php if ($is_admin): ?>
                <a href="admin.php" style="color:#38bdf8; font-size:14px;">⚙️ Admin Panel</a>
            <?php endif; ?>
            <a href="dashboard.php" style="color:#38bdf8; font-size:14px;">← Dashboard</a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert-<?= $message_type === 'success' ? 'success' : 'error' ?>" style="margin-bottom:20px;">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <!-- Permission Note -->
    <?php if (!$is_admin): ?>
    <div class="perm-note">
        🔒 Sebagai <strong>Moderator</strong>, kamu hanya bisa melihat dan mengelola user biasa (User & VIP). 
        Untuk akses penuh, hubungi Admin.
    </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-value"><?= $stats['total'] ?></div>
            <div class="stat-label"><?= $is_admin ? 'Semua User' : 'User & VIP' ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= number_format($stats['total_coins']) ?></div>
            <div class="stat-label">Total Koin</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= number_format($stats['avg_coins'], 0) ?></div>
            <div class="stat-label">Rata-rata Koin</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= $stats['active_streaks'] ?></div>
            <div class="stat-label">Streak ≥ 7 Hari</div>
        </div>
    </div>

    <!-- User Table -->
    <div class="panel-section">
        <h3>👥 Kelola User</h3>

        <form method="GET" action="">
            <div class="filter-bar">
                <input type="text" name="search" placeholder="🔍 Cari username / email..." value="<?= htmlspecialchars($search) ?>">
                <?php if ($is_admin): ?>
                <select name="role">
                    <option value="">Semua Role</option>
                    <option value="admin"     <?= $roleFilter==='admin'?'selected':'' ?>>Admin</option>
                    <option value="moderator" <?= $roleFilter==='moderator'?'selected':'' ?>>Moderator</option>
                    <option value="vip"       <?= $roleFilter==='vip'?'selected':'' ?>>VIP</option>
                    <option value="user"      <?= $roleFilter==='user'?'selected':'' ?>>User</option>
                </select>
                <?php else: ?>
                <select name="role">
                    <option value="">Semua (User & VIP)</option>
                    <option value="vip"  <?= $roleFilter==='vip'?'selected':'' ?>>VIP</option>
                    <option value="user" <?= $roleFilter==='user'?'selected':'' ?>>User</option>
                </select>
                <?php endif; ?>
                <button type="submit" class="btn-sm">Filter</button>
                <a href="moderator.php" class="btn-sm" style="background:#334155;text-align:center;padding:5px 12px;">Reset</a>
            </div>
        </form>

        <p style="font-size:13px; color:#64748b; margin-bottom:12px;">Menampilkan <?= count($users) ?> user</p>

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
                    <th>Last Claim</th>
                    <th>Ubah Role</th>
                    <th>Koin ±</th>
                    <th>Reset Streak</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php
                $canEdit = $is_admin || !in_array($u['role'], ['admin','moderator']);
                ?>
                <tr>
                    <td><?= $u['id'] ?></td>
                    <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td>💰 <?= number_format($u['coin']) ?></td>
                    <td><span class="role-badge role-<?= $u['role'] ?>"><?= $u['role'] ?></span></td>
                    <td>🔥 <?= $u['streak'] ?></td>
                    <td><?= $u['last_daily_claim'] ? date('d/m/y', strtotime($u['last_daily_claim'])) : '—' ?></td>

                    <!-- Ubah Role -->
                    <td>
                        <?php if ($canEdit && $u['id'] !== $_SESSION['user_id']): ?>
                        <form method="POST" class="action-form">
                            <input type="hidden" name="action" value="change_role">
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <select name="target_role">
                                <?php $roles = $is_admin ? ['user','vip','moderator','admin'] : ['user','vip']; ?>
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= ucfirst($r) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn-sm btn-warning">Set</button>
                        </form>
                        <?php else: ?>
                            <span style="color:#64748b;font-size:12px;">—</span>
                        <?php endif; ?>
                    </td>

                    <!-- Koin Adjust -->
                    <td>
                        <?php if ($canEdit): ?>
                        <form method="POST" class="action-form">
                            <input type="hidden" name="action" value="adjust_coins">
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <input type="number" name="amount" placeholder="±koin" style="width:80px;">
                            <button class="btn-sm btn-success">OK</button>
                        </form>
                        <?php else: ?>
                            <span style="color:#64748b;font-size:12px;">—</span>
                        <?php endif; ?>
                    </td>

                    <!-- Reset Streak -->
                    <td>
                        <?php if ($canEdit): ?>
                        <form method="POST" onsubmit="return confirm('Reset streak <?= addslashes($u['username']) ?>?')">
                            <input type="hidden" name="action" value="reset_streak">
                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                            <button class="btn-sm btn-danger">Reset</button>
                        </form>
                        <?php else: ?>
                            <span style="color:#64748b;font-size:12px;">—</span>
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
