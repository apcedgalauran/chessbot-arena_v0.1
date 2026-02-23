<?php
// ============================================================
// GET /api/hint.php — Get a hint from Stockfish
// ============================================================
// Query params:  game_id (int)
// ============================================================
require_once __DIR__ . '/_bootstrap.php';

$gameId = isset($_GET['game_id']) ? (int)$_GET['game_id'] : 0;
if ($gameId <= 0) jsonResponse(['error' => 'game_id required'], 400);

try {
    $chess = new ChessGame();
    $hint  = $chess->getHint($gameId);

    if ($hint) {
        jsonResponse(['status' => 'ok', 'hint' => $hint]);
    } else {
        jsonResponse(['status' => 'error', 'message' => 'No active game or no hint available']);
    }
} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
