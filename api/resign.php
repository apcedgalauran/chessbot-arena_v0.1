<?php
// ============================================================
// POST /api/resign.php — Resign the current game
// ============================================================
// Body (JSON):  game_id (int)
// ============================================================
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['error' => 'POST required'], 405);

$body   = jsonBody();
$gameId = isset($body['game_id']) ? (int)$body['game_id'] : 0;
if ($gameId <= 0) jsonResponse(['error' => 'game_id required'], 400);

try {
    $chess  = new ChessGame();
    $result = $chess->resign($gameId);
    jsonResponse($result);
} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
