<?php
session_start();
require 'config.php';

// Proteksi halaman: Wajib login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Ambil data terbaru dari database
$stmt = $pdo->prepare("SELECT username, coin, role, streak, last_daily_claim FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - Gacha Hub</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="dashboard-container">
        <h1>Selamat Datang, <?= htmlspecialchars($user['username']) ?>! 👋</h1>
        
        <div class="user-info">
            <p>Role: <strong><?= strtoupper(htmlspecialchars($user['role'])) ?></strong></p>
            <p>Koin Kamu: <strong>💰 <?= $user['coin'] ?></strong></p>
            <p>Daily Streak: <strong>🔥 <?= $user['streak'] ?> hari</strong></p>
        </div>

        <div class="menu-section">
            <h3>Aktivitas Game & Hadiah</h3>
            <ul class="menu-list">
                <li><a href="claim_daily.php">🎁 Claim Daily Reward (25 + 2x streak)</a></li>
                <li><a href="game_harta_karun.php">🏴‍☠️ Game Tebak Harta Karun</a></li>
                <li><a href="game_plinko.php">🔵 Game Plinko</a></li>
                <li><a href="game_spin_wheel.php">🎡 Game Spin Wheel</a></li>
                <li><a href="game_poker.php">🃏 Game Blackjack (Poker)</a></li>
            </ul>
        </div>

        <?php if (in_array($user['role'], ['admin', 'moderator'])): ?>
            <div class="menu-section">
                <h3>Panel Staf</h3>
                <ul class="menu-list">
                    <?php if ($user['role'] === 'admin'): ?>
                        <li><a href="admin.php">⚙️ Admin Panel</a></li>
                    <?php endif; ?>
                    <li><a href="moderator.php">🛡️ Moderator Panel</a></li>
                </ul>
            </div>
        <?php endif; ?>

        <a href="logout.php" class="logout-btn">Keluar (Logout)</a>
    </div>
</body>
</html>
