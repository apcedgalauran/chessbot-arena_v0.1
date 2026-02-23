<?php
// ============================================================
// POST /api/depth.php — Change engine difficulty (depth)
// ============================================================
// Body (JSON):  game_id (int), depth (int 1-20)
// ============================================================
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['error' => 'POST required'], 405);

$body   = jsonBody();
$gameId = isset($body['game_id']) ? (int)$body['game_id'] : 0;
$depth  = isset($body['depth'])   ? max(1, min(20, (int)$body['depth'])) : DEFAULT_DEPTH;

if ($gameId <= 0) jsonResponse(['error' => 'game_id required'], 400);

try {
    $db = getDB();
    $stmt = $db->prepare('UPDATE games SET difficulty = :d WHERE id = :id');
    $stmt->execute([':d' => $depth, ':id' => $gameId]);
    jsonResponse(['status' => 'ok', 'depth' => $depth]);
} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
