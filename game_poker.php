<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$BET_OPTIONS = [5, 10, 25, 50, 100];

// Ambil koin user
$stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// --- AJAX: Deal / Hit / Stand / New Game ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    // Helper: nilai kartu
    function cardValue($card) {
        $rank = $card['rank'];
        if (in_array($rank, ['J','Q','K'])) return 10;
        if ($rank === 'A') return 11; // Ace handled separately
        return (int)$rank;
    }

    // Helper: total tangan (Ace bisa 1 atau 11)
    function handTotal($hand) {
        $total = 0;
        $aces  = 0;
        foreach ($hand as $c) {
            $v = cardValue($c);
            if ($c['rank'] === 'A') { $aces++; $total += 11; }
            else $total += $v;
        }
        while ($total > 21 && $aces > 0) {
            $total -= 10;
            $aces--;
        }
        return $total;
    }

    // Build & shuffle deck
    function buildDeck() {
        $suits = ['♠','♥','♦','♣'];
        $ranks = ['2','3','4','5','6','7','8','9','10','J','Q','K','A'];
        $deck = [];
        foreach ($suits as $s) foreach ($ranks as $r) $deck[] = ['suit'=>$s,'rank'=>$r];
        shuffle($deck);
        return $deck;
    }

    // Deal from session deck
    function dealCard() {
        if (empty($_SESSION['poker_deck'])) {
            $_SESSION['poker_deck'] = buildDeck();
        }
        return array_pop($_SESSION['poker_deck']);
    }

    // --- NEW GAME: start bet ---
    if ($action === 'new_game') {
        $bet = (int)($_POST['bet'] ?? 10);
        if (!in_array($bet, [5,10,25,50,100])) $bet = 10;

        // Re-fetch coin
        $stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $u = $stmt->fetch();

        if ($u['coin'] < $bet) {
            echo json_encode(['error' => 'Koin tidak cukup!']); exit;
        }

        // Deduct bet
        $pdo->prepare("UPDATE users SET coin = coin - ?, total_spent = total_spent + ? WHERE id = ?")->execute([$bet, $bet, $user_id]);

        // Fresh deck
        $_SESSION['poker_deck'] = buildDeck();

        // Deal initial hands
        $playerHand = [dealCard(), dealCard()];
        $dealerHand = [dealCard(), dealCard()];

        $_SESSION['poker_bet']    = $bet;
        $_SESSION['poker_player'] = $playerHand;
        $_SESSION['poker_dealer'] = $dealerHand;
        $_SESSION['poker_phase']  = 'player'; // player or done

        $playerTotal = handTotal($playerHand);
        $status = '';
        $phase  = 'player';
        $result = null;
        $newCoins = $u['coin'] - $bet;

        // Check natural blackjack
        if ($playerTotal === 21) {
            $dealerTotal = handTotal($dealerHand);
            if ($dealerTotal === 21) {
                // Push
                $pdo->prepare("UPDATE users SET coin = coin + ? WHERE id = ?")->execute([$bet, $user_id]);
                $status = 'push';
                $result = ['player' => $playerTotal, 'dealer' => $dealerTotal, 'status' => 'push', 'win' => 0];
                $newCoins += $bet;
            } else {
                // Blackjack! 1.5x payout
                $payout = (int)round($bet * 2.5);
                $pdo->prepare("UPDATE users SET coin = coin + ? WHERE id = ?")->execute([$payout, $user_id]);
                $result = ['player' => $playerTotal, 'dealer' => $dealerTotal, 'status' => 'blackjack', 'win' => $payout];
                $newCoins += $payout;
            }
            $phase = 'done';
            $_SESSION['poker_phase'] = 'done';
        }

        $stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $latestUser = $stmt->fetch();

        echo json_encode([
            'phase'       => $phase,
            'player'      => $playerHand,
            'dealer'      => $dealerHand,
            'playerTotal' => handTotal($playerHand),
            'dealerTotal' => handTotal($dealerHand),
            'dealerShow'  => $phase === 'player',
            'result'      => $result,
            'newCoins'    => $latestUser['coin'],
            'bet'         => $bet,
        ]);
        exit;
    }

    // --- HIT ---
    if ($action === 'hit') {
        if (($_SESSION['poker_phase'] ?? '') !== 'player') {
            echo json_encode(['error'=>'Invalid state']); exit;
        }

        $newCard = dealCard();
        $_SESSION['poker_player'][] = $newCard;

        $playerTotal = handTotal($_SESSION['poker_player']);
        $result = null;
        $phase  = 'player';

        if ($playerTotal > 21) {
            // Bust
            $phase = 'done';
            $_SESSION['poker_phase'] = 'done';
            $result = [
                'player' => $playerTotal,
                'dealer' => handTotal($_SESSION['poker_dealer']),
                'status' => 'bust',
                'win'    => 0
            ];
        } elseif ($playerTotal === 21) {
            // Auto stand on 21
            $phase = 'stand_auto';
        }

        $stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $latestUser = $stmt->fetch();

        echo json_encode([
            'phase'       => $phase,
            'player'      => $_SESSION['poker_player'],
            'dealer'      => $_SESSION['poker_dealer'],
            'playerTotal' => $playerTotal,
            'dealerTotal' => handTotal($_SESSION['poker_dealer']),
            'dealerShow'  => true,
            'result'      => $result,
            'newCoins'    => $latestUser['coin'],
            'bet'         => $_SESSION['poker_bet'],
        ]);
        exit;
    }

    // --- STAND / resolve dealer ---
    if ($action === 'stand' || $action === 'stand_auto') {
        if (($_SESSION['poker_phase'] ?? '') !== 'player') {
            echo json_encode(['error'=>'Invalid state']); exit;
        }

        $_SESSION['poker_phase'] = 'done';
        $bet = $_SESSION['poker_bet'];

        // Dealer draws until >= 17
        while (handTotal($_SESSION['poker_dealer']) < 17) {
            $_SESSION['poker_dealer'][] = dealCard();
        }

        $playerTotal = handTotal($_SESSION['poker_player']);
        $dealerTotal = handTotal($_SESSION['poker_dealer']);

        $status = '';
        $payout = 0;

        if ($dealerTotal > 21 || $playerTotal > $dealerTotal) {
            $status = 'win';
            $payout = $bet * 2; // 1:1 payout
        } elseif ($playerTotal === $dealerTotal) {
            $status = 'push';
            $payout = $bet;
        } else {
            $status = 'lose';
            $payout = 0;
        }

        if ($payout > 0) {
            $pdo->prepare("UPDATE users SET coin = coin + ? WHERE id = ?")->execute([$payout, $user_id]);
        }

        $stmt = $pdo->prepare("SELECT coin FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $latestUser = $stmt->fetch();

        echo json_encode([
            'phase'       => 'done',
            'player'      => $_SESSION['poker_player'],
            'dealer'      => $_SESSION['poker_dealer'],
            'playerTotal' => $playerTotal,
            'dealerTotal' => $dealerTotal,
            'dealerShow'  => false,
            'result'      => ['player'=>$playerTotal,'dealer'=>$dealerTotal,'status'=>$status,'win'=>$payout],
            'newCoins'    => $latestUser['coin'],
            'bet'         => $bet,
        ]);
        exit;
    }

    echo json_encode(['error' => 'Unknown action']); exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Poker (Blackjack) - Gacha Hub</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { display: block; min-height: 100vh; }

        .game-container {
            width: min(100% - 32px, 680px);
            margin: 32px auto 48px;
            text-align: center;
        }

        .info-panel {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 14px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 8px;
        }

        .info-panel p { margin: 0; color: #cbd5e1; font-size: 15px; }

        /* Table felt */
        .table-felt {
            background: radial-gradient(ellipse at center, #166534 0%, #14532d 60%, #0f3d22 100%);
            border-radius: 20px;
            border: 4px solid #92400e;
            padding: 24px 16px;
            margin-bottom: 20px;
            min-height: 400px;
            position: relative;
        }

        .hand-label {
            color: rgba(255,255,255,0.7);
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        .hand-total {
            display: inline-block;
            background: rgba(0,0,0,0.5);
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 14px;
            color: #fff;
            margin-bottom: 12px;
        }

        /* Cards */
        .cards-row {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 8px;
            min-height: 100px;
        }

        .card {
            width: 65px;
            height: 95px;
            background: white;
            border-radius: 8px;
            border: 1px solid #ccc;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            font-weight: bold;
            box-shadow: 2px 3px 8px rgba(0,0,0,0.5);
            position: relative;
            user-select: none;
            animation: cardDeal 0.3s ease;
        }

        @keyframes cardDeal {
            from { transform: scale(0.5) rotate(-10deg); opacity: 0; }
            to   { transform: scale(1) rotate(0); opacity: 1; }
        }

        .card.red  { color: #dc2626; }
        .card.black { color: #0f172a; }

        .card .rank { font-size: 20px; line-height: 1; }
        .card .suit { font-size: 24px; line-height: 1; margin-top: 2px; }

        .card.hidden {
            background: repeating-linear-gradient(
                45deg,
                #1e40af,
                #1e40af 10px,
                #1d4ed8 10px,
                #1d4ed8 20px
            );
            border-color: #1e3a8a;
        }

        /* Divider */
        .table-divider {
            border: none;
            border-top: 1px solid rgba(255,255,255,0.15);
            margin: 20px 0;
        }

        /* Bet selector */
        .bet-row {
            display: flex;
            justify-content: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .bet-chip {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            border: 3px solid;
            font-weight: bold;
            font-size: 13px;
            cursor: pointer;
            transition: transform 0.1s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .bet-chip:hover:not(:disabled) { transform: translateY(-4px); }
        .bet-chip.selected { box-shadow: 0 0 0 3px white; }
        .bet-chip:disabled { opacity: 0.4; cursor: not-allowed; }

        .chip-5   { background:#22c55e; border-color:#166534; color:#fff; }
        .chip-10  { background:#3b82f6; border-color:#1d4ed8; color:#fff; }
        .chip-25  { background:#a855f7; border-color:#7e22ce; color:#fff; }
        .chip-50  { background:#f59e0b; border-color:#b45309; color:#0f172a; }
        .chip-100 { background:#ef4444; border-color:#991b1b; color:#fff; }

        /* Action buttons */
        .action-row {
            display: flex;
            gap: 12px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .action-row button {
            width: auto;
            padding: 12px 28px;
            font-size: 15px;
            border-radius: 8px;
            margin-top: 0;
        }

        #btn-stand  { background: #ef4444; }
        #btn-stand:hover { background: #dc2626; }
        #btn-new    { background: #22c55e; color: #0f172a; }
        #btn-new:hover { background: #16a34a; }

        /* Result banner */
        #result-banner {
            display: none;
            padding: 16px;
            border-radius: 10px;
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 16px;
            animation: popIn 0.3s ease;
        }

        @keyframes popIn {
            from { transform: scale(0.8); opacity: 0; }
            to   { transform: scale(1);   opacity: 1; }
        }

        #result-banner.win  { background: #166534; color: #4ade80; border: 1px solid #22c55e; }
        #result-banner.lose { background: #7f1d1d; color: #f87171; border: 1px solid #ef4444; }
        #result-banner.push { background: #1e293b; color: #94a3b8; border: 1px solid #334155; }
        #result-banner.blackjack { background: #422006; color: #fbbf24; border: 1px solid #f59e0b; }

        /* Rules */
        .rules-box {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 16px 20px;
            text-align: left;
            font-size: 13px;
            color: #94a3b8;
            margin-top: 20px;
        }
        .rules-box h4 { color: #f8fafc; margin-bottom: 10px; }
        .rules-box ul { padding-left: 20px; }
        .rules-box li { margin-bottom: 5px; }

        @media (max-width: 480px) {
            .card { width: 54px; height: 80px; font-size: 15px; }
            .card .suit { font-size: 20px; }
        }
    </style>
</head>
<body>
<main class="game-container">
    <h2>🃏 Blackjack (Poker)</h2>

    <div class="info-panel">
        <p>Koin: <strong>💰 <span id="coin-display"><?= $user['coin'] ?></span></strong></p>
        <p id="bet-info">Pilih taruhan di bawah</p>
    </div>

    <!-- Result Banner -->
    <div id="result-banner"></div>

    <!-- Table -->
    <div class="table-felt">
        <!-- Dealer -->
        <div class="hand-label">🤖 Dealer</div>
        <div class="hand-total">Total: <span id="dealer-total">—</span></div>
        <div class="cards-row" id="dealer-cards"></div>

        <hr class="table-divider">

        <!-- Player -->
        <div class="hand-label">👤 Kamu</div>
        <div class="hand-total">Total: <span id="player-total">—</span></div>
        <div class="cards-row" id="player-cards"></div>
    </div>

    <!-- Bet Chips -->
    <div id="bet-section">
        <p style="color:#94a3b8; font-size:13px; margin-bottom:10px;">Pilih taruhan:</p>
        <div class="bet-row" id="chip-row">
            <button class="bet-chip chip-5"   data-bet="5"   onclick="selectBet(5,this)">5</button>
            <button class="bet-chip chip-10"  data-bet="10"  onclick="selectBet(10,this)">10</button>
            <button class="bet-chip chip-25"  data-bet="25"  onclick="selectBet(25,this)">25</button>
            <button class="bet-chip chip-50"  data-bet="50"  onclick="selectBet(50,this)">50</button>
            <button class="bet-chip chip-100" data-bet="100" onclick="selectBet(100,this)">100</button>
        </div>
    </div>

    <!-- Action Buttons -->
    <div class="action-row" style="margin-top:16px;">
        <button id="btn-new"   onclick="newGame()">🃏 Deal!</button>
        <button id="btn-hit"   onclick="hit()"   disabled>👊 Hit</button>
        <button id="btn-stand" onclick="stand()" disabled>✋ Stand</button>
    </div>

    <!-- Rules -->
    <div class="rules-box">
        <h4>📖 Cara Main Blackjack</h4>
        <ul>
            <li>Tujuan: total kartu mendekati atau sama dengan <strong>21</strong> tanpa melebihi.</li>
            <li>Kartu J, Q, K = 10. Kartu A = 1 atau 11 (otomatis dipilih yang terbaik).</li>
            <li><strong>Hit</strong>: ambil kartu tambahan. <strong>Stand</strong>: berhenti, biarkan dealer bermain.</li>
            <li>Dealer wajib Hit jika total < 17.</li>
            <li><strong>Blackjack</strong> (21 dari 2 kartu pertama) = menang 2.5x taruhan.</li>
            <li>Menang biasa = 2x taruhan. Seri (Push) = taruhan kembali.</li>
        </ul>
    </div>

    <p style="margin-top:20px;"><a href="dashboard.php">← Kembali ke Dashboard</a></p>
</main>

<script>
let selectedBet = 10;
let gamePhase = 'idle'; // idle | player | done

function selectBet(amount, el) {
    if (gamePhase !== 'idle') return;
    selectedBet = amount;
    document.querySelectorAll('.bet-chip').forEach(c => c.classList.remove('selected'));
    el.classList.add('selected');
    document.getElementById('bet-info').textContent = `Taruhan: 💰 ${amount} koin`;
}

// Default select 10
document.querySelector('[data-bet="10"]').classList.add('selected');
document.getElementById('bet-info').textContent = 'Taruhan: 💰 10 koin';

function suitColor(suit) {
    return (suit === '♥' || suit === '♦') ? 'red' : 'black';
}

function renderCard(card, hidden = false) {
    const div = document.createElement('div');
    div.className = hidden ? 'card hidden' : `card ${suitColor(card.suit)}`;
    if (!hidden) {
        div.innerHTML = `<div class="rank">${card.rank}</div><div class="suit">${card.suit}</div>`;
    }
    return div;
}

function renderHands(data) {
    const playerEl = document.getElementById('player-cards');
    const dealerEl = document.getElementById('dealer-cards');
    playerEl.innerHTML = '';
    dealerEl.innerHTML = '';

    data.player.forEach(c => playerEl.appendChild(renderCard(c)));

    if (data.dealerShow && data.phase === 'player') {
        // Show first dealer card, hide second
        dealerEl.appendChild(renderCard(data.dealer[0]));
        dealerEl.appendChild(renderCard(null, true));
        document.getElementById('dealer-total').textContent = '?';
    } else {
        data.dealer.forEach(c => dealerEl.appendChild(renderCard(c)));
        document.getElementById('dealer-total').textContent = data.dealerTotal;
    }

    document.getElementById('player-total').textContent = data.playerTotal;
}

function showResult(result) {
    const banner = document.getElementById('result-banner');
    const { status, win, player, dealer } = result;
    let msg = '';
    let cls = '';

    if (status === 'blackjack') {
        msg = `🎰 BLACKJACK! Kamu menang ${win} koin!`;
        cls = 'blackjack';
    } else if (status === 'win') {
        msg = `🎉 Menang! +${win} koin dikembalikan (Player ${player} vs Dealer ${dealer})`;
        cls = 'win';
    } else if (status === 'push') {
        msg = `🤝 Seri! Taruhan dikembalikan. (${player} vs ${dealer})`;
        cls = 'push';
    } else if (status === 'bust') {
        msg = `💥 Bust! Total kamu ${player} > 21. Taruhan hangus.`;
        cls = 'lose';
    } else {
        msg = `😢 Kalah. Dealer ${dealer} vs Kamu ${player}.`;
        cls = 'lose';
    }

    banner.textContent = msg;
    banner.className = cls;
    banner.style.display = 'block';
}

function setButtons(phase) {
    gamePhase = phase;
    document.getElementById('btn-new').disabled   = (phase === 'player');
    document.getElementById('btn-hit').disabled   = (phase !== 'player');
    document.getElementById('btn-stand').disabled = (phase !== 'player');
    document.querySelectorAll('.bet-chip').forEach(c => c.disabled = (phase === 'player'));
}

async function postAction(action, extra = {}) {
    const body = new URLSearchParams({ ajax: '1', action, ...extra });
    const resp = await fetch('game_poker.php', { method: 'POST', body });
    return resp.json();
}

async function newGame() {
    document.getElementById('result-banner').style.display = 'none';
    const data = await postAction('new_game', { bet: selectedBet });
    if (data.error) { alert(data.error); return; }

    document.getElementById('coin-display').textContent = data.newCoins;
    renderHands(data);

    if (data.phase === 'done') {
        showResult(data.result);
        setButtons('done');
        setTimeout(() => setButtons('idle'), 100);
    } else {
        setButtons('player');
    }
}

async function hit() {
    const data = await postAction('hit');
    if (data.error) { alert(data.error); return; }

    renderHands(data);

    if (data.phase === 'bust') {
        showResult(data.result);
        setButtons('done');
        document.getElementById('coin-display').textContent = data.newCoins;
        setTimeout(() => setButtons('idle'), 100);
    } else if (data.phase === 'stand_auto') {
        await stand();
    }
}

async function stand() {
    const data = await postAction('stand');
    if (data.error) { alert(data.error); return; }

    renderHands(data);
    document.getElementById('coin-display').textContent = data.newCoins;
    showResult(data.result);
    setButtons('done');
    setTimeout(() => setButtons('idle'), 100);
}
</script>
</body>
</html>
