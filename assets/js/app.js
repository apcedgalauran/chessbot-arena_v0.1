// ============================================================
// ChessBot Arena — Frontend Application (JavaScript)
// ============================================================
// Communicates with PHP API endpoints, renders chess board,
// handles user input, and provides real-time game updates.
// ============================================================

const API_BASE = 'api';

// ── Global State ──────────────────────────────────────────
let currentGameId   = null;
let currentFen      = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';
let playerColor     = 'white';
let boardFlipped    = false;
let timerEnabled    = false;
let timerMinutes    = 10;
let incrementSecs   = 0;
let timerWhiteSecs  = 600;
let timerBlackSecs  = 600;
let isWhiteTurn     = true;
let timerInterval   = null;
let pollInterval    = null;
let evalHistory     = [];
let pendingPromotion = null;
let selectedColor   = 'white';

// ── Piece Unicode Map ─────────────────────────────────────
const PIECE_UNICODE = {
    'K': '♔', 'Q': '♕', 'R': '♖', 'B': '♗', 'N': '♘', 'P': '♙',
    'k': '♚', 'q': '♛', 'r': '♜', 'b': '♝', 'n': '♞', 'p': '♟',
};

// ── Quality Emoticons ─────────────────────────────────────
const QUALITY_MAP = {
    'BRILLIANT':  { emoticon: '(@_@)', label: 'Brilliant!',  class: 'q-brilliant',  color: '#22d3ee' },
    'GOOD':       { emoticon: '(^_^)', label: 'Good!',       class: 'q-good',       color: '#4ade80' },
    'INAC':       { emoticon: '(._o)', label: 'Inaccuracy',  class: 'q-inaccuracy', color: '#facc15' },
    'MISTAKE':    { emoticon: '(T_T)', label: 'Mistake..',   class: 'q-mistake',    color: '#fb923c' },
    'BLUNDER':    { emoticon: '(X_X)', label: 'Blunder!!!',  class: 'q-blunder',    color: '#f87171' },
};

// ============================================================
// INITIALIZATION
// ============================================================
document.addEventListener('DOMContentLoaded', () => {
    renderBoard(currentFen);
    loadGamesList();
    checkForActiveGame();

    // Enter key submits move
    document.getElementById('moveInput').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') submitMove();
    });
});

// ============================================================
// CHESS BOARD RENDERING
// ============================================================
function parseFen(fen) {
    const board = [];
    const rows = fen.split(' ')[0].split('/');
    for (let r = 0; r < 8; r++) {
        const row = [];
        for (let c = 0; c < rows[r].length; c++) {
            const ch = rows[r][c];
            if (ch >= '1' && ch <= '8') {
                for (let e = 0; e < parseInt(ch); e++) row.push(null);
            } else {
                row.push(ch);
            }
        }
        board.push(row);
    }
    return board;
}

function renderBoard(fen) {
    const container = document.getElementById('chessBoard');
    container.innerHTML = '';
    const board = parseFen(fen);
    const flipped = boardFlipped;

    for (let r = 0; r < 8; r++) {
        for (let c = 0; c < 8; c++) {
            const row = flipped ? 7 - r : r;
            const col = flipped ? 7 - c : c;
            const isLight = (row + col) % 2 === 0;
            const piece = board[row][col];

            const sq = document.createElement('div');
            sq.className = `aspect-square flex items-center justify-center ${isLight ? 'sq-light' : 'sq-dark'} piece relative`;
            sq.dataset.row = row;
            sq.dataset.col = col;

            if (piece) {
                sq.textContent = PIECE_UNICODE[piece] || '';
            }

            // Rank labels (left side)
            if (c === 0) {
                const label = document.createElement('span');
                label.className = `absolute top-0.5 left-0.5 text-xs font-bold ${isLight ? 'text-amber-800' : 'text-amber-200'} opacity-60`;
                label.textContent = 8 - row;
                sq.appendChild(label);
            }

            container.appendChild(sq);
        }
    }
}

function flipBoard() {
    boardFlipped = !boardFlipped;
    renderBoard(currentFen);
}

// ============================================================
// API CALLS
// ============================================================
async function apiCall(endpoint, method = 'GET', body = null) {
    const opts = { method, headers: { 'Content-Type': 'application/json' } };
    if (body) opts.body = JSON.stringify(body);

    try {
        const res = await fetch(`${API_BASE}/${endpoint}`, opts);
        const data = await res.json();
        setConnected(true);
        return data;
    } catch (err) {
        console.error('API error:', err);
        setConnected(false);
        return null;
    }
}

function setConnected(ok) {
    document.getElementById('connectionDot').className = `w-2.5 h-2.5 rounded-full inline-block ${ok ? 'bg-green-500' : 'bg-red-500'}`;
    document.getElementById('connectionLabel').textContent = ok ? 'Connected' : 'Disconnected';
}

// ============================================================
// CHECK FOR ACTIVE GAME
// ============================================================
async function checkForActiveGame() {
    const data = await apiCall('status.php');
    if (data && data.status === 'ok' && data.game) {
        loadGameState(data);
    }
}

function loadGameState(data) {
    const game = data.game;
    currentGameId   = game.id;
    currentFen      = game.current_fen;
    playerColor     = game.player_color;
    timerMinutes    = game.timer_minutes;
    incrementSecs   = game.increment_seconds;
    timerEnabled    = timerMinutes > 0;

    boardFlipped = (playerColor === 'black');
    renderBoard(currentFen);
    updateGameInfo(game);
    updateMoveHistory(data.moves || []);
    updateStats(data.stats);

    if (game.status === 'active') {
        startTimer();
    }
}

// ============================================================
// NEW GAME
// ============================================================
function openNewGameModal() {
    document.getElementById('newGameModal').classList.remove('hidden');
}

function closeNewGameModal() {
    document.getElementById('newGameModal').classList.add('hidden');
}

function selectColor(color) {
    selectedColor = color;
    const wBtn = document.getElementById('cfgWhiteBtn');
    const bBtn = document.getElementById('cfgBlackBtn');
    if (color === 'white') {
        wBtn.className = 'flex-1 py-2 rounded-lg font-semibold transition bg-white text-gray-900 border-2 border-indigo-500';
        bBtn.className = 'flex-1 py-2 rounded-lg font-semibold transition bg-gray-700 text-gray-300 border-2 border-transparent';
    } else {
        bBtn.className = 'flex-1 py-2 rounded-lg font-semibold transition bg-gray-900 text-white border-2 border-indigo-500';
        wBtn.className = 'flex-1 py-2 rounded-lg font-semibold transition bg-gray-700 text-gray-300 border-2 border-transparent';
    }
}

async function startNewGame() {
    const difficulty = parseInt(document.getElementById('cfgDifficulty').value);
    const timer      = parseInt(document.getElementById('cfgTimer').value);
    const increment  = parseInt(document.getElementById('cfgIncrement').value);

    closeNewGameModal();
    showThinking(true);

    const data = await apiCall('start.php', 'POST', {
        difficulty,
        timer,
        increment,
        player_color: selectedColor,
    });

    showThinking(false);

    if (data && data.status === 'ok') {
        currentGameId = data.game_id;
        currentFen    = data.fen;
        playerColor   = data.player_color;
        timerMinutes  = timer;
        incrementSecs = increment;
        timerEnabled  = timer > 0;
        boardFlipped  = (playerColor === 'black');
        isWhiteTurn   = true;
        evalHistory   = [];

        timerWhiteSecs = timer * 60;
        timerBlackSecs = timer * 60;

        renderBoard(currentFen);
        updateGameInfo({
            id: currentGameId, status: 'active',
            player_color: playerColor, difficulty,
            timer_minutes: timer, increment_seconds: increment,
        });
        resetHistoryAndStats();

        if (data.ai_first_move) {
            showAiMove(data.ai_first_move);
        }

        startTimer();
    }
}

// ============================================================
// SUBMIT MOVE
// ============================================================
async function submitMove() {
    const input = document.getElementById('moveInput');
    const move  = input.value.trim().toLowerCase();
    const errEl = document.getElementById('moveError');
    errEl.classList.add('hidden');

    if (!currentGameId) {
        showError('No active game. Start a new game first.');
        return;
    }
    if (move.length < 4 || move.length > 5) {
        showError('Enter a valid UCI move (e.g. e2e4)');
        return;
    }

    input.value = '';
    showThinking(true);

    const data = await apiCall('move.php', 'POST', {
        game_id: currentGameId,
        move: move,
    });

    showThinking(false);

    if (!data) {
        showError('Server error. Check connection.');
        return;
    }

    switch (data.status) {
        case 'ok':
            currentFen = data.fen;
            renderBoard(currentFen);
            showEvalFeedback(data.eval_label, data.eval_cp);
            showAiMove(data.best_move);
            addMoveToHistory(move, data.best_move, data.eval_cp, data.eval_label);
            applyIncrement();
            switchTurn();
            break;

        case 'illegal':
            showError('Illegal move! Try again.');
            flashBoard();
            break;

        case 'promote':
            pendingPromotion = move;
            document.getElementById('promotionModal').classList.remove('hidden');
            break;

        case 'checkmate':
            currentFen = data.fen || currentFen;
            renderBoard(currentFen);
            if (data.eval_label) showEvalFeedback(data.eval_label, data.eval_cp);
            if (data.best_move) showAiMove(data.best_move);
            showGameOver('Checkmate', data.winner + ' wins!');
            stopTimer();
            break;

        case 'stalemate':
            showGameOver('Stalemate', 'The game is a draw.');
            stopTimer();
            break;
    }

    refreshGameState();
}

async function promoteWith(piece) {
    document.getElementById('promotionModal').classList.add('hidden');
    if (!pendingPromotion) return;
    const fullMove = pendingPromotion + piece;
    pendingPromotion = null;

    document.getElementById('moveInput').value = fullMove;
    await submitMove();
}

// ============================================================
// HINT
// ============================================================
async function requestHint() {
    if (!currentGameId) return;
    const data = await apiCall(`hint.php?game_id=${currentGameId}`);
    if (data && data.hint) {
        const card = document.getElementById('hintCard');
        document.getElementById('hintLabel').textContent = data.hint.toUpperCase();
        card.classList.remove('hidden');
        setTimeout(() => card.classList.add('hidden'), 5000);
    }
}

// ============================================================
// RESIGN / DRAW
// ============================================================
async function resignGame() {
    if (!currentGameId) return;
    if (!confirm('Are you sure you want to resign?')) return;
    const data = await apiCall('resign.php', 'POST', { game_id: currentGameId });
    if (data) {
        showGameOver('Resigned', (data.winner || '') + ' wins by resignation.');
        stopTimer();
    }
}

async function offerDraw() {
    if (!currentGameId) return;
    if (!confirm('Offer a draw?')) return;
    const data = await apiCall('draw.php', 'POST', { game_id: currentGameId });
    if (data) {
        showGameOver('Draw Agreed', 'The game ended in a draw.');
        stopTimer();
    }
}

// ============================================================
// UI UPDATE HELPERS
// ============================================================
function updateGameInfo(game) {
    document.getElementById('gameIdLabel').textContent = game.id;
    document.getElementById('depthLabel').textContent  = game.difficulty;
    document.getElementById('colorLabel').textContent  = game.player_color === 'white' ? 'White' : 'Black';

    const badge = document.getElementById('gameStatusBadge');
    badge.textContent = game.status.charAt(0).toUpperCase() + game.status.slice(1);
    badge.className = 'ml-2 px-2 py-0.5 rounded text-xs font-semibold ' +
        (game.status === 'active' ? 'bg-green-600' : 'bg-gray-600');
}

function showError(msg) {
    const el = document.getElementById('moveError');
    el.textContent = msg;
    el.classList.remove('hidden');
    setTimeout(() => el.classList.add('hidden'), 4000);
}

function showThinking(on) {
    const bar = document.getElementById('evalBar');
    if (on) bar.classList.add('eval-thinking');
    else    bar.classList.remove('eval-thinking');
}

function showEvalFeedback(label, cp) {
    const card = document.getElementById('evalFeedback');
    const q = QUALITY_MAP[label] || QUALITY_MAP['GOOD'];

    document.getElementById('evalEmoticon').textContent     = q.emoticon;
    document.getElementById('evalQualityLabel').textContent  = q.label;
    document.getElementById('evalQualityLabel').style.color  = q.color;
    document.getElementById('evalCpLabel').textContent       = (cp >= 0 ? '+' : '') + (cp / 100).toFixed(2);
    card.classList.remove('hidden');

    // Update eval bar (range about -1000 to +1000 cp → 0% to 100%)
    const clamped = Math.max(-1000, Math.min(1000, cp));
    const pct = ((clamped + 1000) / 2000) * 100;
    document.getElementById('evalBar').style.width = pct + '%';
    document.getElementById('evalText').textContent = (cp >= 0 ? '+' : '') + (cp / 100).toFixed(1);

    // Track for graph
    evalHistory.push(cp / 100);
    drawEvalChart();
}

function showAiMove(move) {
    if (!move || move === '(none)') return;
    document.getElementById('aiMoveLabel').textContent = move.toUpperCase();
    document.getElementById('aiMoveCard').classList.remove('hidden');
}

function flashBoard() {
    const board = document.getElementById('chessBoard');
    board.style.outline = '3px solid #f87171';
    setTimeout(() => { board.style.outline = 'none'; }, 800);
}

// ============================================================
// MOVE HISTORY TABLE
// ============================================================
function addMoveToHistory(playerMove, aiMove, evalCp, quality) {
    const body = document.getElementById('moveHistoryBody');
    // Remove "No moves" placeholder
    if (body.children.length === 1 && body.children[0].querySelector('td[colspan]')) {
        body.innerHTML = '';
    }

    const moveNum = body.children.length + 1;
    const q = QUALITY_MAP[quality] || {};
    const isPlayerWhite = playerColor === 'white';

    const tr = document.createElement('tr');
    tr.className = 'border-b border-gray-700/50 hover:bg-gray-700/30';
    tr.innerHTML = `
        <td class="py-1.5 px-2 text-gray-500 font-mono">${moveNum}</td>
        <td class="py-1.5 px-2 font-mono">${isPlayerWhite ? playerMove : (aiMove || '-')}</td>
        <td class="py-1.5 px-2 font-mono">${isPlayerWhite ? (aiMove || '-') : playerMove}</td>
        <td class="py-1.5 px-2 font-mono text-sm">${evalCp != null ? ((evalCp >= 0 ? '+' : '') + (evalCp/100).toFixed(1)) : '-'}</td>
        <td class="py-1.5 px-2"><span class="${q.class || ''} text-xs font-semibold">${q.label || '-'}</span></td>
    `;
    body.appendChild(tr);
    tr.scrollIntoView({ behavior: 'smooth', block: 'end' });
}

function updateMoveHistory(moves) {
    const body = document.getElementById('moveHistoryBody');
    body.innerHTML = '';
    if (!moves || moves.length === 0) {
        body.innerHTML = '<tr><td colspan="5" class="py-4 text-center text-gray-500">No moves yet</td></tr>';
        return;
    }

    // Group moves by move_number
    const grouped = {};
    moves.forEach(m => {
        const num = m.move_number;
        if (!grouped[num]) grouped[num] = {};
        grouped[num][m.side] = m;
    });

    Object.keys(grouped).sort((a,b) => a-b).forEach(num => {
        const g = grouped[num];
        const w = g.white;
        const b = g.black;
        const q = w && w.move_quality ? QUALITY_MAP[w.move_quality.toUpperCase()] || QUALITY_MAP[w.move_quality === 'inaccuracy' ? 'INAC' : w.move_quality.toUpperCase()] : {};
        const evalCp = w ? w.evaluation_cp : (b ? b.evaluation_cp : null);

        const tr = document.createElement('tr');
        tr.className = 'border-b border-gray-700/50 hover:bg-gray-700/30';
        tr.innerHTML = `
            <td class="py-1.5 px-2 text-gray-500 font-mono">${num}</td>
            <td class="py-1.5 px-2 font-mono">${w ? w.move_uci : '-'}</td>
            <td class="py-1.5 px-2 font-mono">${b ? b.move_uci : '-'}</td>
            <td class="py-1.5 px-2 font-mono text-sm">${evalCp != null ? ((evalCp >= 0 ? '+' : '') + (evalCp/100).toFixed(1)) : '-'}</td>
            <td class="py-1.5 px-2"><span class="${q.class || ''} text-xs font-semibold">${q.label || '-'}</span></td>
        `;
        body.appendChild(tr);

        if (evalCp !== null) evalHistory.push(evalCp / 100);
    });
    drawEvalChart();
}

function updateStats(stats) {
    if (!stats) return;
    document.getElementById('statBrilliant').textContent  = stats.brilliant  || 0;
    document.getElementById('statGood').textContent       = stats.good       || 0;
    document.getElementById('statInaccuracy').textContent = stats.inaccuracy || 0;
    document.getElementById('statMistake').textContent    = stats.mistake    || 0;
    document.getElementById('statBlunder').textContent    = stats.blunder    || 0;
}

function resetHistoryAndStats() {
    document.getElementById('moveHistoryBody').innerHTML = '<tr><td colspan="5" class="py-4 text-center text-gray-500">No moves yet</td></tr>';
    ['statBrilliant','statGood','statInaccuracy','statMistake','statBlunder'].forEach(id => {
        document.getElementById(id).textContent = '0';
    });
    document.getElementById('evalFeedback').classList.add('hidden');
    document.getElementById('aiMoveCard').classList.add('hidden');
    document.getElementById('hintCard').classList.add('hidden');
    evalHistory = [];
    drawEvalChart();
}

// ============================================================
// EVALUATION CHART (Canvas)
// ============================================================
function drawEvalChart() {
    const canvas = document.getElementById('evalChart');
    const ctx    = canvas.getContext('2d');
    const W = canvas.width  = canvas.offsetWidth * 2;
    const H = canvas.height = 300;
    ctx.clearRect(0, 0, W, H);

    // Background
    ctx.fillStyle = '#1f2937';
    ctx.fillRect(0, 0, W, H);

    // Zero line
    ctx.strokeStyle = '#4b5563';
    ctx.lineWidth   = 1;
    ctx.setLineDash([4, 4]);
    ctx.beginPath();
    ctx.moveTo(0, H/2);
    ctx.lineTo(W, H/2);
    ctx.stroke();
    ctx.setLineDash([]);

    if (evalHistory.length < 2) {
        ctx.fillStyle = '#6b7280';
        ctx.font = '24px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('Evaluation graph appears here', W/2, H/2 + 8);
        return;
    }

    const maxAbs = Math.max(5, ...evalHistory.map(v => Math.abs(v)));
    const stepX  = W / (evalHistory.length - 1);

    // Fill area
    ctx.beginPath();
    ctx.moveTo(0, H/2);
    evalHistory.forEach((v, i) => {
        const x = i * stepX;
        const y = H/2 - (v / maxAbs) * (H/2 - 10);
        ctx.lineTo(x, y);
    });
    ctx.lineTo((evalHistory.length - 1) * stepX, H/2);
    ctx.closePath();

    const grad = ctx.createLinearGradient(0, 0, 0, H);
    grad.addColorStop(0, 'rgba(255,255,255,0.15)');
    grad.addColorStop(0.5, 'rgba(255,255,255,0)');
    grad.addColorStop(1, 'rgba(0,0,0,0.15)');
    ctx.fillStyle = grad;
    ctx.fill();

    // Line
    ctx.beginPath();
    evalHistory.forEach((v, i) => {
        const x = i * stepX;
        const y = H/2 - (v / maxAbs) * (H/2 - 10);
        if (i === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
    });
    ctx.strokeStyle = '#818cf8';
    ctx.lineWidth   = 3;
    ctx.stroke();

    // Dots
    evalHistory.forEach((v, i) => {
        const x = i * stepX;
        const y = H/2 - (v / maxAbs) * (H/2 - 10);
        ctx.beginPath();
        ctx.arc(x, y, 4, 0, Math.PI * 2);
        ctx.fillStyle = v >= 0 ? '#4ade80' : '#f87171';
        ctx.fill();
    });

    // Labels
    ctx.fillStyle = '#9ca3af';
    ctx.font = '20px sans-serif';
    ctx.textAlign = 'left';
    ctx.fillText('+' + maxAbs.toFixed(1), 4, 22);
    ctx.fillText('-' + maxAbs.toFixed(1), 4, H - 6);
}

// ============================================================
// TIMER
// ============================================================
function startTimer() {
    stopTimer();
    if (!timerEnabled) return;

    timerWhiteSecs = timerMinutes * 60;
    timerBlackSecs = timerMinutes * 60;
    updateTimerDisplay();

    timerInterval = setInterval(() => {
        if (isWhiteTurn) {
            if (timerWhiteSecs > 0) timerWhiteSecs--;
        } else {
            if (timerBlackSecs > 0) timerBlackSecs--;
        }
        updateTimerDisplay();

        if (timerWhiteSecs <= 0 || timerBlackSecs <= 0) {
            stopTimer();
        }
    }, 1000);
}

function stopTimer() {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
}

function switchTurn() {
    isWhiteTurn = !isWhiteTurn;
}

function applyIncrement() {
    if (!timerEnabled || incrementSecs <= 0) return;
    if (isWhiteTurn) timerWhiteSecs += incrementSecs;
    else             timerBlackSecs += incrementSecs;
    updateTimerDisplay();
}

function updateTimerDisplay() {
    document.getElementById('timerWhite').textContent = formatTimerSecs(timerWhiteSecs);
    document.getElementById('timerBlack').textContent = formatTimerSecs(timerBlackSecs);
}

function formatTimerSecs(s) {
    const m = Math.floor(s / 60);
    const sec = s % 60;
    return String(m).padStart(2, '0') + ':' + String(sec).padStart(2, '0');
}

// ============================================================
// GAME OVER MODAL
// ============================================================
function showGameOver(title, message) {
    document.getElementById('gameOverTitle').textContent   = title;
    document.getElementById('gameOverMessage').textContent = message;
    document.getElementById('gameOverModal').classList.remove('hidden');
    document.getElementById('gameStatusBadge').textContent = title;
    document.getElementById('gameStatusBadge').className   = 'ml-2 px-2 py-0.5 rounded text-xs font-semibold bg-gray-600';
}

function closeGameOverModal() {
    document.getElementById('gameOverModal').classList.add('hidden');
}

// ============================================================
// GAMES LIST
// ============================================================
async function loadGamesList() {
    const data = await apiCall('games.php');
    if (!data || !data.games) return;

    const container = document.getElementById('pastGamesList');
    if (data.games.length === 0) {
        container.innerHTML = '<p class="text-gray-500 text-sm">No games yet.</p>';
        return;
    }

    container.innerHTML = '';
    data.games.forEach(g => {
        const div = document.createElement('div');
        div.className = 'game-item flex justify-between items-center text-sm';
        div.onclick = () => loadPastGame(g.id);

        const statusColor = g.status === 'active' ? 'text-green-400' : 'text-gray-400';
        const moves = g.total_moves || 0;

        div.innerHTML = `
            <div>
                <span class="font-mono text-gray-500">#${g.id}</span>
                <span class="${statusColor} ml-2 font-semibold">${g.status}</span>
                ${g.winner ? `<span class="ml-1 text-gray-400">(${g.winner})</span>` : ''}
            </div>
            <div class="text-gray-500 text-xs">
                ${moves} moves · Depth ${g.difficulty}
            </div>
        `;
        container.appendChild(div);
    });
}

async function loadPastGame(gameId) {
    const data = await apiCall(`status.php?game_id=${gameId}`);
    if (data && data.status === 'ok') {
        loadGameState(data);
    }
}

// ============================================================
// REFRESH STATE
// ============================================================
async function refreshGameState() {
    if (!currentGameId) return;
    const data = await apiCall(`status.php?game_id=${currentGameId}`);
    if (data && data.status === 'ok') {
        const game = data.game;
        currentFen = game.current_fen;
        renderBoard(currentFen);
        updateStats(data.stats);
        updateGameInfo(game);
    }
    loadGamesList();
}
