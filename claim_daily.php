<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT coin, streak, last_daily_claim, role, total_spent FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$today = date('Y-m-d');
$last_claim = $user['last_daily_claim'];
$streak = $user['streak'];
$message = "";

if ($last_claim !== $today) {
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    
    if ($last_claim === $yesterday) {
        $streak++;
    } else {
        $streak = 1; 
    }

    // Hitung base reward: 25 + (2 * streak)
    $base_reward = 25 + (2 * $streak);
    
    // Jika role-nya VIP, kalikan 3!
    $multiplier_reward = ($user['role'] === 'vip') ? 3 : 1;
    $final_reward = $base_reward * $multiplier_reward;
    
    // Update data ke database
    $updateStmt = $pdo->prepare("UPDATE users SET coin = coin + ?, streak = ?, last_daily_claim = ? WHERE id = ?");
    $updateStmt->execute([$final_reward, $streak, $today, $user_id]);
    
    $message = "Klaim Berhasil! Kamu mendapat $final_reward koin" . ($user['role'] === 'vip' ? " (Bonus VIP 3x lipat! 🌟)" : "") . ". Streak: $streak hari.";
} else {
    $message = "Sabar bos, kamu sudah ambil jatah harianmu hari ini!";
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daily Reward - Gacha Hub</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="dashboard-container" style="text-align: center;">
        <h2>🎁 Daily Reward</h2>
        <p style="margin: 20px 0; font-size: 16px;"><?= htmlspecialchars($message) ?></p>
        <p>Total Pengeluaran Gacha Kamu: <strong><?= $user['total_spent'] ?> / 5000 Koin</strong></p>
        <?php if ($user['role'] !== 'vip'): ?>
            <p style="font-size: 13px; color: #94a3b8; margin-top: 5px;">(Habiskan total 5.000 koin untuk otomatis jadi VIP dan dapat 3x Daily Reward!)</p>
        <?php else: ?>
            <p style="font-size: 13px; color: #38bdf8; margin-top: 5px;">✨ Status kamu saat ini adalah VIP!</p>
        <?php endif; ?>
        <br>
        <a href="dashboard.php" class="logout-btn" style="background-color: #334155;">← Kembali ke Dashboard</a>
    </div>
</body>
</html>