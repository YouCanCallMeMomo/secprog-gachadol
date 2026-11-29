<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$base_cost = 1; // Biaya dasar 1x

// Ambil koin user terbaru
$stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$message = "";

// 1. Handle saat user menekan tombol Start / Pilih Multiplier
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'start') {
    $multiplier = isset($_POST['multiplier']) ? (int)$_POST['multiplier'] : 1;
    $allowed_multipliers = [1, 5, 10, 25];
    
    if (!in_array($multiplier, $allowed_multipliers)) {
        $message = "Multiplier tidak valid!";
    } else {
        $total_cost = $base_cost * $multiplier;
        
        // Cek dulu apakah koin cukup sebelum dipotong
        if ($user['coin'] < $total_cost) {
            $message = "Koin tidak cukup untuk bermain dengan kelipatan {$multiplier}x! Silakan ambil daily reward dulu.";
        } else {
            // Potong koin, update total_spent, dan cek kenaikan VIP sekaligus (hanya 1 kali query)
            $updateStmt = $pdo->prepare("
                UPDATE users 
                SET coin = coin - ?, 
                    total_spent = total_spent + ?,
                    role = CASE 
                        WHEN role = 'user' AND (total_spent + ?) >= 5000 THEN 'vip' 
                        ELSE role 
                    END
                WHERE id = ?
            ");
            $updateStmt->execute([$total_cost, $total_cost, $total_cost, $user_id]);
            
            // Generate isi 16 tiles (4x4)
            // 1x 3x, 1x 2x, 10x 1x (balik modal), 4x bom (0x)
            $board = array_merge(
                [3, 2],
                array_fill(0, 10, 1),
                array_fill(0, 4, 0)
            );
            shuffle($board);
            
            // Simpan state game ke session
            $_SESSION['harta_board'] = $board;
            $_SESSION['harta_multiplier'] = $multiplier;
            $_SESSION['harta_played'] = false;
            
            header("Location: game_harta_karun.php");
            exit;
        }
    }
}

// 2. Handle saat user mengeklik salah satu dari 16 kotak (index 0 - 15)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'dig') {
    if (isset($_SESSION['harta_board']) && isset($_SESSION['harta_played']) && !$_SESSION['harta_played']) {
        $tile_index = (int)$_POST['tile_index'];
        if ($tile_index >= 0 && $tile_index < 16) {
            $multiplier = $_SESSION['harta_multiplier'];
            $board = $_SESSION['harta_board'];
            
            $reward_multiplier = $board[$tile_index];
            $win_amount = ($base_cost * $multiplier) * $reward_multiplier;
            
            // Tambahkan hadiah ke koin user jika menang (>0)
            if ($win_amount > 0) {
                $addReward = $pdo->prepare("UPDATE users SET coin = coin + ? WHERE id = ?");
                $addReward->execute([$win_amount, $user_id]);
            }
            
            // Tandai game sudah selesai
            $_SESSION['harta_played'] = true;
            $_SESSION['last_result'] = [
                'tile' => $tile_index,
                'reward_mult' => $reward_multiplier,
                'win_amount' => $win_amount,
                'board' => $board
            ];
            
            header("Location: game_harta_karun.php");
            exit;
        }
    }
}

// Ambil koin terbaru untuk tampilan
$stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tebak Harta Karun - Gacha Hub</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .game-container {
            max-width: 500px;
            margin: 40px auto;
            text-align: center;
        }
        .grid-board {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-top: 20px;
        }
        .tile {
            background-color: #334155;
            border: 2px solid #475569;
            border-radius: 8px;
            aspect-ratio: 1;
            font-size: 24px;
            font-weight: bold;
            color: white;
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .tile:hover:not(:disabled) {
            background-color: #475569;
            border-color: #38bdf8;
        }
        .info-panel {
            background-color: #1e293b;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #334155;
        }
        .multiplier-selector {
            margin: 15px 0;
        }
        .multiplier-selector select {
            padding: 8px;
            background-color: #0f172a;
            color: white;
            border: 1px solid #475569;
            border-radius: 6px;
        }
    </style>
</head>
<body>
    <div class="game-container">
        <h2>🏴‍☠️ Tebak Harta Karun & Bom</h2>
        <div class="info-panel">
            <p>Koin Kamu: <strong>💰 <?= $user['coin'] ?></strong></p>
            <p style="font-size: 13px; color: #94a3b8; margin-top: 5px;">Biaya dasar: 1 koin × Multiplier</p>
        </div>

        <?php if ($message): ?>
            <div class="alert-error"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php 
        $is_playing = isset($_SESSION['harta_board']) && isset($_SESSION['harta_played']) && !$_SESSION['harta_played'];
        $last_res = isset($_SESSION['last_result']) ? $_SESSION['last_result'] : null;
        ?>

        <?php if (!$is_playing): ?>
            <form method="POST" action="">
                <input type="hidden" name="action" value="start">
                <div class="multiplier-selector">
                    <label>Pilih Kelipatan Taruhan:</label><br><br>
                    <select name="multiplier">
                        <option value="1">1x (Modal 1 Koin)</option>
                        <option value="5">5x (Modal 5 Koin)</option>
                        <option value="10">10x (Modal 10 Koin)</option>
                        <option value="25">25x (Modal 25 Koin)</option>
                    </select>
                </div>
                <button type="submit">Mulai Gali (Start)!</button>
            </form>

            <?php if ($last_res): ?>
                <div style="margin-top: 25px; background: #1e293b; padding: 15px; border-radius: 8px; border: 1px solid #334155;">
                    <h3>Hasil Ronde Sebelumnya:</h3>
                    <p style="margin-top: 10px; font-size: 16px;">
                        <?php 
                        $rm = $last_res['reward_mult'];
                        if ($rm == 3) echo "🎉 **JACKPOT 3x!** Kamu dapat " . $last_res['win_amount'] . " koin!";
                        elseif ($rm == 2) echo "💰 **Harta Karun 2x!** Kamu dapat " . $last_res['win_amount'] . " koin!";
                        elseif ($rm == 1) echo "✨ **Harta Karun 1x!** Balik modal " . $last_res['win_amount'] . " koin.";
                        else echo "💥 **BOOM!** Zonk, zonk, zonk (0 koin).";
                        ?>
                    </p>
                <?php unset($_SESSION['last_result']); ?>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <p>Pilih 1 dari 16 kotak di bawah ini untuk digali!</p>
            <div class="grid-board">
                <?php for ($i = 0; $i < 16; $i++): ?>
                    <form method="POST" action="" style="display:inline;">
                        <input type="hidden" name="action" value="dig">
                        <input type="hidden" name="tile_index" value="<?= $i ?>">
                        <button type="submit" class="tile">?</button>
                    </form>
                <?php endfor; ?>
            </div>
        <?php endif; ?>

        <br>
        <p><a href="dashboard.php">← Kembali ke Dashboard</a></p>
    </div>
</body>
</html>
