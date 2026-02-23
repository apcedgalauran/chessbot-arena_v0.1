<?php
// ============================================================
// GET /api/games.php — List all games (for dashboard)
// ============================================================
require_once __DIR__ . '/_bootstrap.php';

try {
    $db   = getDB();
    $stmt = $db->query('SELECT g.*, s.total_moves, s.brilliant, s.good, s.inaccuracy, s.mistake, s.blunder
                         FROM games g
                         LEFT JOIN game_stats s ON s.game_id = g.id
                         ORDER BY g.id DESC
                         LIMIT 50');
    $games = $stmt->fetchAll();
    jsonResponse(['status' => 'ok', 'games' => $games]);
} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
