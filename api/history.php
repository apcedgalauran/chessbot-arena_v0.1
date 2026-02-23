<?php
// ============================================================
// GET /api/history.php — Get move history for a game
// ============================================================
// Query params:  game_id (int)
// ============================================================
require_once __DIR__ . '/_bootstrap.php';

$gameId = isset($_GET['game_id']) ? (int)$_GET['game_id'] : 0;
if ($gameId <= 0) jsonResponse(['error' => 'game_id required'], 400);

try {
    $chess   = new ChessGame();
    $history = $chess->getMoveHistory($gameId);
    $game    = $chess->getGame($gameId);

    jsonResponse([
        'status'  => 'ok',
        'game_id' => $gameId,
        'game_status' => $game ? $game['status'] : 'unknown',
        'moves'   => $history,
    ]);
} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
