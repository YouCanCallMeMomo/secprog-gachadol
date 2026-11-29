<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plinko - Gacha Hub</title>
    <link rel="stylesheet" href="style.css">
    <style>
        body { display: block; min-height: 100vh; }
        .game-container {
            width: min(100% - 32px, 600px);
            margin: 40px auto;
            text-align: center;
        }
        .info-panel {
            background-color: #1e293b;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #334155;
        }
        .info-panel p { margin: 5px 0; }
        #game-container {
            position: relative;
            width: 100%;
            margin: 0 auto;
            aspect-ratio: 6 / 8; /* Maintain board proportions */
        }
        canvas {
            display: block;
            width: 100%;
            height: 100%;
            border-radius: 12px;
            background: #0f172a;
            border: 1px solid #334155;
        }
        .drop-btn {
            width: auto;
            margin: 0;
            padding: 11px 24px;
        }
        .game-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 16px;
        }
        .score-label {
            color: #94a3b8;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: .5px;
        }
        #score-display {
            display: block;
            color: #38bdf8;
            font-size: 28px;
            font-weight: bold;
        }
        .instructions {
            margin: 16px 0;
            color: #94a3b8;
            font-size: 14px;
        }
        @media (max-width: 480px) {
            .game-container { width: min(100% - 20px, 600px); margin: 24px auto; }
            .game-header { align-items: stretch; flex-direction: column; }
            .drop-btn { width: 100%; }
        }
    </style>
</head>
<body>

    <main class="game-container">
        <h2>🎯 Plinko</h2>
        <div class="info-panel">
            <div class="game-header">
                <div>
                    <span class="score-label">Total Skor</span>
                    <span id="score-display">0</span>
                </div>
                <button id="drop-btn" class="drop-btn">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="m12 8 4 4-4 4"></path><path d="M8 12h8"></path></svg>
                    Jatuhkan Bola
                </button>
            </div>
        </div>

        <div id="game-container">
            <canvas id="plinko-canvas"></canvas>
        </div>

        <p class="instructions">Jatuhkan bola dan lihat pantulannya melewati pasak. Bola yang masuk ke slot luar mendapat pengali lebih tinggi!</p>
        <p><a href="dashboard.php">← Kembali ke Dashboard</a></p>
    </main>

    <script>
        /**
         * Game Configuration and State
         */
        const canvas = document.getElementById('plinko-canvas');
        const ctx = canvas.getContext('2d');
        const scoreDisplay = document.getElementById('score-display');
        const dropBtn = document.getElementById('drop-btn');

        // Internal resolution for physics and crisp drawing
        const WIDTH = 600;
        const HEIGHT = 800;
        canvas.width = WIDTH;
        canvas.height = HEIGHT;

        let score = 0;
        let balls = [];
        let pegs = [];
        let buckets = [];

        // Animation parameters
        const JUMP_SPEED = 0.02; 
        const JUMP_HEIGHT = 18;  
        const BALL_RADIUS = 7;
        const PEG_RADIUS = 4;

        // Board layout parameters
        const ROWS = 17; // 17 rows of pegs creates exactly 18 slots at the bottom
        const PEG_SPACING_X = WIDTH / 19; 
        const PEG_SPACING_Y = 35;
        const START_Y = 80;
        const BUCKET_HEIGHT = 28;

        /**
         * Initialize Board Structure
         */
        function getPegPos(row, col) {
            const numCols = row + 1; 
            const rowWidth = (numCols - 1) * PEG_SPACING_X;
            const startX = (WIDTH - rowWidth) / 2;
            return {
                x: startX + col * PEG_SPACING_X,
                y: START_Y + row * PEG_SPACING_Y
            };
        }

        function initBoard() {
            pegs = [];
            buckets = [];

            // Generate Pegs in a perfect discrete triangle
            for (let row = 0; row < ROWS; row++) {
                const numCols = row + 1; 
                for (let col = 0; col < numCols; col++) {
                    pegs.push(getPegPos(row, col));
                }
            }

            // Generate Buckets (Slots at the bottom)
            // Multipliers: Custom exact 18-tier sequence
            const multipliers = [1000, 50, 30, 20, 10, 5, 1, 0.5, 0.1, 0.1, 0.5, 1, 5, 10, 20, 30, 50, 1000];
            const numBuckets = multipliers.length;

            for (let i = 0; i < numBuckets; i++) {
                // The buckets sit perfectly aligned with the "virtual" next row of pegs
                let virtualPeg = getPegPos(ROWS, i);
                buckets.push({
                    x: virtualPeg.x - PEG_SPACING_X / 2 + 2, // Center the box with a small gap
                    y: virtualPeg.y, // Y-coordinate exactly follows the triangular grid
                    width: PEG_SPACING_X - 4,
                    height: BUCKET_HEIGHT,
                    multiplier: multipliers[i]
                });
            }
        }

        /**
         * Game Loop & Physics Update
         */
        function update() {
            for (let i = balls.length - 1; i >= 0; i--) {
                let ball = balls[i];

                ball.progress += JUMP_SPEED;
                
                if (ball.progress >= 1) {
                    ball.progress = 0;
                    ball.currentStep++;
                    
                    // Check if ball has reached the bottom of the bucket
                    if (ball.currentStep >= ball.path.length - 1) {
                        const points = buckets[ball.finalCol].multiplier * 100;
                        score += points;
                        animateScoreUpdate();
                        balls.splice(i, 1);
                        continue;
                    }
                }

                // Interpolate position along the predefined path
                let p1 = ball.path[ball.currentStep];
                let p2 = ball.path[ball.currentStep + 1];
                let t = ball.progress;
                
                if (ball.currentStep === 0) {
                    // Step 0: Dropping from sky onto first peg
                    ball.x = p1.x + (p2.x - p1.x) * t;
                    ball.y = p1.y + (p2.y - p1.y) * (t * t); 
                } else if (ball.currentStep === ROWS) {
                    // Final Drop: Falling from last peg into the bucket
                    ball.x = p1.x + (p2.x - p1.x) * t;
                    ball.y = p1.y + (p2.y - p1.y) * t;
                } else {
                    // Parabolic jump between pegs
                    ball.x = p1.x + (p2.x - p1.x) * t;
                    ball.y = p1.y + (p2.y - p1.y) * t - (4 * t * (1 - t) * JUMP_HEIGHT);
                }
            }
        }

        /**
         * Render Loop
         */
        function draw() {
            // Clear canvas
            ctx.clearRect(0, 0, WIDTH, HEIGHT);

            // Draw Background 
            ctx.fillStyle = '#1a252f';
            ctx.fillRect(0, 0, WIDTH, HEIGHT);

            // Draw Pegs
            ctx.fillStyle = '#f8fafc'; // Clean white pegs
            for (let peg of pegs) {
                ctx.beginPath();
                ctx.arc(peg.x, peg.y, PEG_RADIUS, 0, Math.PI * 2);
                ctx.fill();
            }

            // Draw Buckets
            for (let i = 0; i < buckets.length; i++) {
                let bucket = buckets[i];
                
                // Draw standalone rounded white box for bucket
                ctx.fillStyle = '#ffffff';
                ctx.beginPath();
                ctx.roundRect(bucket.x, bucket.y, bucket.width, bucket.height, 4);
                ctx.fill();

                // Bucket Text / Multiplier
                ctx.fillStyle = '#0f172a'; // Dark slate text
                ctx.font = 'bold 11px Inter, sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(bucket.multiplier, bucket.x + bucket.width / 2, bucket.y + bucket.height / 2);
            }

            // Draw Balls
            for (let ball of balls) {
                ctx.beginPath();
                ctx.arc(ball.x, ball.y, ball.radius, 0, Math.PI * 2);
                ctx.fillStyle = ball.color;
                ctx.fill();
            }
        }

        function loop() {
            update();
            draw();
            requestAnimationFrame(loop);
        }

        /**
         * Interactions and Utilities
         */
        function dropBall() {
            let col = 0;
            let startPos = getPegPos(0, 0);
            
            // Generate exact mathematical path beforehand
            let path = [{
                x: startPos.x,
                y: startPos.y - 40 
            }];
            
            // Offset logic for flush visual bounce on top of pegs
            const offset = BALL_RADIUS + PEG_RADIUS;

            path.push({x: startPos.x, y: startPos.y - offset}); // Hit the first peg
            
            // Discrete 50/50 bounces down the pyramid
            for (let row = 1; row < ROWS; row++) {
                if (Math.random() > 0.5) {
                    col++;
                }
                let peg = getPegPos(row, col);
                path.push({x: peg.x, y: peg.y - offset});
            }
            
            // Final bounce decision off the very last peg into a slot
            if (Math.random() > 0.5) {
                col++;
            }
            
            // Settle flush into the final calculated bucket box
            let finalSlot = getPegPos(ROWS, col); 
            path.push({
                x: finalSlot.x,
                y: finalSlot.y + BUCKET_HEIGHT / 2
            });

            balls.push({
                path: path,
                currentStep: 0,
                progress: 0,
                radius: BALL_RADIUS,
                color: '#60a5fa', // Blue balls for slight contrast
                finalCol: col,
                x: path[0].x,
                y: path[0].y
            });
        }

        function animateScoreUpdate() {
            scoreDisplay.innerText = score;
            // Removed sudden popping/flashing animations to prevent visual fatigue/triggers
        }

        // Event Listeners
        dropBtn.addEventListener('click', dropBall);

        // Allow dropping ball by tapping/clicking anywhere on canvas top half
        canvas.addEventListener('mousedown', (e) => {
            const rect = canvas.getBoundingClientRect();
            const y = e.clientY - rect.top;
            if(y < rect.height / 3) {
                dropBall();
            }
        });

        // Initialize and start game
        initBoard();
        loop();

    </script>
</body>
</html>
