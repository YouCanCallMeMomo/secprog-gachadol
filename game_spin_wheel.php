<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = "";
$message_type = "";
$spin_cost = 10; // Biaya spin 10 koin

// Ambil data user
$stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Handle spin request (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'spin') {
    header('Content-Type: application/json');

    // Cek koin cukup
    if ($user['coin'] < $spin_cost) {
        echo json_encode(['success' => false, 'message' => 'Koin tidak cukup! Butuh ' . $spin_cost . ' koin untuk spin.']);
        exit;
    }

    // Kurangi koin
    $pdo->prepare("UPDATE users SET coin = coin - ?, total_spent = total_spent + ? WHERE id = ?")
        ->execute([$spin_cost, $spin_cost, $user_id]);

    // Daftar hadiah dan bobotnya
    $prizes = [
        ['label' => '💀 ZONK',    'coins' => 0,    'weight' => 30, 'color' => '#ef4444'],
        ['label' => '🪨 +5',      'coins' => 5,    'weight' => 25, 'color' => '#64748b'],
        ['label' => '🥉 +20',     'coins' => 20,   'weight' => 20, 'color' => '#cd7f32'],
        ['label' => '🥈 +50',     'coins' => 50,   'weight' => 12, 'color' => '#94a3b8'],
        ['label' => '🥇 +100',    'coins' => 100,  'weight' => 8,  'color' => '#fbbf24'],
        ['label' => '💎 +250',    'coins' => 250,  'weight' => 3,  'color' => '#38bdf8'],
        ['label' => '🌟 +500',    'coins' => 500,  'weight' => 1,  'color' => '#a855f7'],
        ['label' => '🎰 JACKPOT', 'coins' => 1000, 'weight' => 1,  'color' => '#f59e0b'],
    ];

    // RNG berbobot
    $totalWeight = array_sum(array_column($prizes, 'weight'));
    $rand = rand(1, $totalWeight);
    $cumulative = 0;
    $result = $prizes[0];
    $resultIndex = 0;

    foreach ($prizes as $i => $prize) {
        $cumulative += $prize['weight'];
        if ($rand <= $cumulative) {
            $result = $prize;
            $resultIndex = $i;
            break;
        }
    }

    // Tambah koin jika menang
    if ($result['coins'] > 0) {
        $pdo->prepare("UPDATE users SET coin = coin + ? WHERE id = ?")
            ->execute([$result['coins'], $user_id]);
    }

    // Ambil koin terbaru
    $stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $newUser = $stmt->fetch();

    // Hitung total segmen untuk animasi sudut
    $totalSegments = count($prizes);
    $segmentAngle = 360 / $totalSegments;
    // Sudut target = tengah segmen yang menang, diputar beberapa kali penuh
    $targetAngle = (360 * 5) + ($segmentAngle * $resultIndex) + ($segmentAngle / 2);

    echo json_encode([
        'success'      => true,
        'result'       => $result,
        'resultIndex'  => $resultIndex,
        'targetAngle'  => $targetAngle,
        'newCoins'     => $newUser['coin'],
        'prizes'       => $prizes,
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Spin Wheel - Gacha Hub</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { display: block; min-height: 100vh; }

        .game-container {
            width: min(100% - 32px, 640px);
            margin: 32px auto;
            text-align: center;
        }

        .info-panel {
            background-color: #1e293b;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid #334155;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .info-panel p { margin: 0; color: #cbd5e1; font-size: 15px; }

        /* Wheel Area */
        .wheel-wrapper {
            position: relative;
            display: inline-block;
            margin: 10px auto 24px;
        }

        /* Triangle pointer */
        .wheel-pointer {
            position: absolute;
            top: -18px;
            left: 50%;
            transform: translateX(-50%);
            width: 0;
            height: 0;
            border-left: 18px solid transparent;
            border-right: 18px solid transparent;
            border-top: 36px solid #f8fafc;
            z-index: 10;
            filter: drop-shadow(0 2px 6px rgba(0,0,0,0.6));
        }

        #spin-canvas {
            display: block;
            border-radius: 50%;
            box-shadow: 0 0 32px rgba(56, 189, 248, 0.3), 0 0 0 4px #334155;
        }

        .spin-btn {
            margin-top: 0;
            padding: 14px 40px;
            font-size: 16px;
            border-radius: 50px;
            background: linear-gradient(135deg, #38bdf8, #0ea5e9);
            letter-spacing: 0.5px;
        }

        .spin-btn:disabled {
            background: #334155;
            color: #64748b;
            cursor: not-allowed;
        }

        .cost-label {
            color: #94a3b8;
            font-size: 13px;
            margin-top: 8px;
        }

        /* Result popup */
        #result-popup {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.75);
            z-index: 100;
            justify-content: center;
            align-items: center;
        }

        #result-popup.show { display: flex; }

        .popup-box {
            background: #1e293b;
            border: 2px solid #334155;
            border-radius: 16px;
            padding: 36px 44px;
            text-align: center;
            max-width: 360px;
            width: 90%;
            animation: popIn 0.3s ease;
        }

        @keyframes popIn {
            from { transform: scale(0.7); opacity: 0; }
            to   { transform: scale(1);   opacity: 1; }
        }

        .popup-box h2 { font-size: 28px; margin-bottom: 10px; }
        .popup-box .prize-label { font-size: 42px; font-weight: bold; margin: 16px 0; }
        .popup-box p { color: #94a3b8; }
        .popup-close {
            margin-top: 20px;
            padding: 10px 28px;
            border-radius: 8px;
            font-size: 14px;
        }

        /* Prize table */
        .prize-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            font-size: 14px;
        }

        .prize-table th {
            background: #0f172a;
            padding: 8px 12px;
            color: #94a3b8;
            font-weight: 600;
            text-align: left;
        }

        .prize-table td {
            padding: 8px 12px;
            border-top: 1px solid #334155;
        }

        .prize-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 6px;
            vertical-align: middle;
        }

        @media (max-width: 480px) {
            .info-panel { justify-content: center; }
            .popup-box { padding: 24px 20px; }
        }
    </style>
</head>
<body>
<main class="game-container">
    <h2>🎡 Spin Wheel</h2>

    <div class="info-panel">
        <p>Koin: <strong>💰 <span id="coin-display"><?= $user['coin'] ?></span></strong></p>
        <p>Biaya: <strong>🎟️ <?= $spin_cost ?> koin / spin</strong></p>
    </div>

    <div class="wheel-wrapper">
        <div class="wheel-pointer"></div>
        <canvas id="spin-canvas" width="440" height="440"></canvas>
    </div>

    <br>
    <button class="spin-btn" id="spin-btn">🎰 PUTAR!</button>
    <p class="cost-label">Setiap spin membutuhkan <?= $spin_cost ?> koin</p>

    <div style="margin-top: 32px; background:#1e293b; border-radius:10px; border:1px solid #334155; padding:16px;">
        <h3 style="color:#94a3b8; font-size:14px; text-transform:uppercase; letter-spacing:.5px; margin-bottom:8px;">Tabel Hadiah</h3>
        <table class="prize-table">
            <thead>
                <tr><th>Hadiah</th><th>Koin</th><th>Peluang</th></tr>
            </thead>
            <tbody id="prize-tbody"></tbody>
        </table>
    </div>

    <p style="margin-top:20px;"><a href="dashboard.php">← Kembali ke Dashboard</a></p>
</main>

<!-- Result popup -->
<div id="result-popup">
    <div class="popup-box">
        <h2 id="popup-title">🎉</h2>
        <div class="prize-label" id="popup-prize"></div>
        <p id="popup-coins"></p>
        <p id="popup-balance" style="margin-top:6px; font-size:13px;"></p>
        <button class="popup-close" onclick="closePopup()">OK, Lanjut!</button>
    </div>
</div>

<script>
const prizes = [
    { label: '💀 ZONK',    coins: 0,    weight: 30, color: '#ef4444' },
    { label: '🪨 +5',      coins: 5,    weight: 25, color: '#64748b' },
    { label: '🥉 +20',     coins: 20,   weight: 20, color: '#cd7f32' },
    { label: '🥈 +50',     coins: 50,   weight: 12, color: '#94a3b8' },
    { label: '🥇 +100',    coins: 100,  weight: 8,  color: '#fbbf24' },
    { label: '💎 +250',    coins: 250,  weight: 3,  color: '#38bdf8' },
    { label: '🌟 +500',    coins: 500,  weight: 1,  color: '#a855f7' },
    { label: '🎰 JACKPOT', coins: 1000, weight: 1,  color: '#f59e0b' },
];

const totalWeight = prizes.reduce((s, p) => s + p.weight, 0);

// Fill prize table
const tbody = document.getElementById('prize-tbody');
prizes.forEach(p => {
    const pct = ((p.weight / totalWeight) * 100).toFixed(1);
    tbody.innerHTML += `<tr>
        <td><span class="prize-dot" style="background:${p.color}"></span>${p.label}</td>
        <td>${p.coins}</td>
        <td>${pct}%</td>
    </tr>`;
});

// --- Canvas Wheel ---
const canvas = document.getElementById('spin-canvas');
const ctx = canvas.getContext('2d');
const W = canvas.width;
const H = canvas.height;
const cx = W / 2, cy = H / 2;
const R = W / 2 - 10;
const segCount = prizes.length;
const segAngle = (2 * Math.PI) / segCount;

let currentAngle = 0;
let spinning = false;

function drawWheel(angleOffset) {
    ctx.clearRect(0, 0, W, H);

    // Draw segments
    prizes.forEach((p, i) => {
        const start = angleOffset + i * segAngle;
        const end   = start + segAngle;

        // Segment fill
        ctx.beginPath();
        ctx.moveTo(cx, cy);
        ctx.arc(cx, cy, R, start, end);
        ctx.closePath();
        ctx.fillStyle = p.color;
        ctx.fill();

        // Segment border
        ctx.strokeStyle = '#0f172a';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Label text
        ctx.save();
        ctx.translate(cx, cy);
        ctx.rotate(start + segAngle / 2);
        ctx.textAlign = 'right';
        ctx.fillStyle = '#ffffff';
        ctx.font = `bold ${segCount > 8 ? 11 : 13}px Segoe UI, sans-serif`;
        ctx.shadowColor = 'rgba(0,0,0,0.7)';
        ctx.shadowBlur = 4;
        ctx.fillText(p.label, R - 14, 5);
        ctx.restore();
    });

    // Center circle
    ctx.beginPath();
    ctx.arc(cx, cy, 28, 0, Math.PI * 2);
    ctx.fillStyle = '#0f172a';
    ctx.fill();
    ctx.strokeStyle = '#334155';
    ctx.lineWidth = 3;
    ctx.stroke();

    // Center icon
    ctx.fillStyle = '#38bdf8';
    ctx.font = 'bold 18px Segoe UI';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('🎰', cx, cy);
}

drawWheel(currentAngle);

// --- Spin Animation ---
let animStart = null;
let animDuration = 5000; // ms
let startAngle = 0;
let totalRotation = 0;

function easeOut(t) {
    return 1 - Math.pow(1 - t, 4);
}

function animate(ts) {
    if (!animStart) animStart = ts;
    const elapsed = ts - animStart;
    const progress = Math.min(elapsed / animDuration, 1);
    const eased = easeOut(progress);

    const angle = startAngle + totalRotation * eased;
    currentAngle = angle;
    drawWheel(angle);

    if (progress < 1) {
        requestAnimationFrame(animate);
    } else {
        spinning = false;
        document.getElementById('spin-btn').disabled = false;
    }
}

function startSpin(targetAngleDeg) {
    // Convert deg to rad, server sends full rotation + offset
    totalRotation = (targetAngleDeg * Math.PI) / 180;
    startAngle = currentAngle;
    animStart = null;
    spinning = true;
    requestAnimationFrame(animate);
}

// --- Spin button ---
document.getElementById('spin-btn').addEventListener('click', async () => {
    if (spinning) return;

    const btn = document.getElementById('spin-btn');
    btn.disabled = true;

    const resp = await fetch('game_spin_wheel.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=spin'
    });

    const data = await resp.json();

    if (!data.success) {
        alert(data.message);
        btn.disabled = false;
        return;
    }

    // Start wheel animation
    startSpin(data.targetAngle);

    // Show popup after animation
    setTimeout(() => {
        document.getElementById('coin-display').textContent = data.newCoins;
        const popup = document.getElementById('result-popup');
        const prize = data.result;

        if (prize.coins === 0) {
            document.getElementById('popup-title').textContent = '💀 Zonk!';
            document.getElementById('popup-prize').textContent = prize.label;
            document.getElementById('popup-coins').textContent = 'Sayang sekali, tidak ada hadiah kali ini.';
        } else if (prize.coins >= 1000) {
            document.getElementById('popup-title').textContent = '🎊 JACKPOT!!!';
            document.getElementById('popup-prize').textContent = prize.label;
            document.getElementById('popup-prize').style.color = '#f59e0b';
            document.getElementById('popup-coins').textContent = `Kamu menang ${prize.coins} koin!`;
        } else {
            document.getElementById('popup-title').textContent = '🎉 Selamat!';
            document.getElementById('popup-prize').textContent = prize.label;
            document.getElementById('popup-prize').style.color = prize.color;
            document.getElementById('popup-coins').textContent = `Kamu mendapat ${prize.coins} koin!`;
        }

        document.getElementById('popup-balance').textContent = `Saldo koin sekarang: 💰 ${data.newCoins}`;
        popup.classList.add('show');
    }, animDuration + 300);
});

function closePopup() {
    document.getElementById('result-popup').classList.remove('show');
    document.getElementById('popup-prize').style.color = '';
}
</script>
</body>
</html>
