<?php
// ============================================================
// POST /api/move.php — Submit a player move
// ============================================================
// Body (JSON):
//   game_id   (int, required)
//   move      (string, UCI notation e.g. "e2e4", "e7e8q")
// ============================================================
require_once __DIR__ . '/_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'POST required'], 405);
}

$body = jsonBody();

$gameId = isset($body['game_id']) ? (int)$body['game_id'] : 0;
$move   = isset($body['move'])    ? strtolower(trim($body['move'])) : '';

if ($gameId <= 0 || strlen($move) < 4) {
    jsonResponse(['error' => 'game_id and move are required'], 400);
}

try {
    $chess  = new ChessGame();
    $result = $chess->processMove($gameId, $move);

    // Build response matching what the Arduino serial protocol expects
    $response = ['status' => $result['status']];

    switch ($result['status']) {
        case 'ok':
            $response['eval_label'] = $result['eval_label'];   // BRILLIANT, GOOD, INAC, MISTAKE, BLUNDER
            $response['best_move']  = $result['best_move'];     // AI counter-move
            $response['eval_cp']    = $result['eval_cp'];       // centipawn eval
            $response['fen']        = $result['fen'];           // board state after both moves
            break;
        case 'illegal':
            // Nothing extra needed
            break;
        case 'promote':
            // Arduino must resend move with promotion piece appended (e.g. e7e8q)
            break;
        case 'checkmate':
            $response['winner']     = $result['winner'];
            $response['eval_label'] = $result['eval_label'] ?? null;
            $response['best_move']  = $result['best_move']  ?? null;
            break;
        case 'stalemate':
            $response['eval_label'] = $result['eval_label'] ?? null;
            $response['best_move']  = $result['best_move']  ?? null;
            break;
    }

    jsonResponse($response);
} catch (Exception $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
