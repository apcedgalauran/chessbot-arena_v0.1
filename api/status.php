<?php
// ============================================================
// GET /api/status.php — Get current game state
// ============================================================
// Query params:
//   game_id   (int, optional — defaults to latest active game)
// ============================================================
require_once __DIR__ . '/_bootstrap.php';

$gameId = isset($_GET['game_id']) ? (int)$_GET['game_id'] : 0;

try {
    $chess = new ChessGame();

    if ($gameId > 0) {
        $game = $chess->getGame($gameId);
    } else {
        $game = $chess->getActiveGame();
    }

    if (!$game) {
        jsonResponse(['status' => 'no_game', 'message' => 'No active game found']);
    }

    $history = $chess->getMoveHistory((int)$game['id']);

    // Fetch stats
    $db = getDB();
    $stmt = $db->prepare('SELECT * FROM game_stats WHERE game_id = :gid');
    $stmt->execute([':gid' => $game['id']]);
    $stats = $stmt->fetch() ?: null;

    jsonResponse([
        'status'       => 'ok',
        'game'         => [
            'id'               => (int) $game['id'],
            'status'           => $game['status'],
            'player_color'     => $game['player_color'],
            'difficulty'       => (int) $game['difficulty'],
            'timer_minutes'    => (int) $game['timer_minutes'],
            'increment_seconds'=> (int) $game['increment_seconds'],
            'current_fen'      => $game['current_fen'],
            'winner'           => $game['winner'],
            'result_reason'    => $game['result_reason'],
            'created_at'       => $game['created_at'],
        ],
        'moves'        => $history,
        'stats'        => $stats,
    ]);
} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
