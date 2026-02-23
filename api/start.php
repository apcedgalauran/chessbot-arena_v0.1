<?php
// ============================================================
// POST /api/start.php — Start a new game
// ============================================================
// Body (JSON):
//   difficulty      (int, 1-10, default 5)
//   timer           (int, minutes, 0=off, default 10)
//   increment       (int, seconds, default 0)
//   player_color    ("white" | "black", default "white")
// ============================================================
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'POST required'], 405);
}

$body = jsonBody();

$difficulty  = isset($body['difficulty'])   ? max(1, min(20, (int)$body['difficulty'])) : DEFAULT_DEPTH;
$timer       = isset($body['timer'])        ? max(0, (int)$body['timer'])               : 10;
$increment   = isset($body['increment'])    ? max(0, (int)$body['increment'])           : 0;
$playerColor = isset($body['player_color']) && $body['player_color'] === 'black' ? 'black' : 'white';

try {
    $chess = new ChessGame();
    $game  = $chess->startGame($difficulty, $timer, $increment, $playerColor);
    jsonResponse([
        'status'  => 'ok',
        'game_id' => (int) $game['id'],
        'fen'     => $game['current_fen'],
        'player_color' => $playerColor,
        'ai_first_move' => $game['ai_first_move'] ?? null,
    ]);
} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
