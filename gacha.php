<?php
session_start();
require 'config.php';

$user_id = $_SESSION['user_id'];
$multiplier = isset($_POST['multiplier']) ? (int)$_POST['multiplier'] : 1; 

// Validasi multiplier (hanya boleh 1, 5, 10, atau 25)
$allowed_multipliers = [1, 5, 10, 25];
if (!in_array($multiplier, $allowed_multipliers)) {
    die("Dilarang nge-cheat multiplier!");
}

$base_cost = 10;
$total_cost = $base_cost * $multiplier;

// Cek koin user
$stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if ($user['coin'] < $total_cost) {
    echo "Koin tidak cukup! Silakan farming daily reward dulu ya.";
} else {
    // Kurangi koin user dulu (bayar tiket masuk)
    $updateCoin = $pdo->prepare("UPDATE users SET coin = coin - ? WHERE id = ?");
    $updateCoin->execute([$total_cost, $user_id]);
    
    // LOGIKA GACHA SIMPEL (RNG)
    $rng = rand(1, 100);
    $prize = 0;
    
    if ($rng <= 5) {
        // 5% Chance Jackpot!
        $prize = 100 * $multiplier;
        $msg = "JACKPOT!!! 🎉 Dapet harta karun utama!";
    } elseif ($rng <= 30) {
        // 25% Chance menang balik modal + untung dikit
        $prize = 20 * $multiplier;
        $msg = "Lumayan, nemu emas batangan! 💰";
    } else {
        // 70% Chance ampas / zonk
        $prize = 0;
        $msg = "Yah... ampas. Cuma dapet batu. 🪨";
    }
    
    // Kalau menang, tambahkan hadiahnya ke koin user
    if ($prize > 0) {
        $addPrize = $pdo->prepare("UPDATE users SET coin = coin + ? WHERE id = ?");
        $addPrize->execute([$prize, $user_id]);
    }
    
    echo $msg . " (Hasil koin: +$prize)";
}
?>