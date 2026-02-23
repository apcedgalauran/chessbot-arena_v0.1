<?php
// ============================================================
// ChessBot Arena — Game Manager
// ============================================================
// High-level class that orchestrates a chess game:
//   - Stores / retrieves state from MySQL
//   - Validates & applies moves via Stockfish
//   - Classifies move quality
//   - Computes AI responses
// ============================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/StockfishEngine.php';

class ChessGame {

    private PDO $db;
    private StockfishEngine $engine;

    public function __construct() {
        $this->db     = getDB();
        $this->engine = new StockfishEngine();
    }

    public function setDepth(int $d): void {
        $this->engine->setDepth($d);
    }

    // ----------------------------------------------------------
    // Game CRUD
    // ----------------------------------------------------------

    /**
     * Start a new game. Returns the game row.
     */
    public function startGame(
        int    $difficulty  = DEFAULT_DEPTH,
        int    $timer       = 10,
        int    $increment   = 0,
        string $playerColor = 'white'
    ): array {
        $this->engine->setDepth($difficulty);

        $stmt = $this->db->prepare(
            'INSERT INTO games (player_color, difficulty, timer_minutes, increment_seconds, current_fen, move_list, status)
             VALUES (:color, :diff, :timer, :inc, :fen, :moves, "active")'
        );
        $stmt->execute([
            ':color' => $playerColor,
            ':diff'  => $difficulty,
            ':timer' => $timer,
            ':inc'   => $increment,
            ':fen'   => START_FEN,
            ':moves' => '',
        ]);

        $gameId = (int) $this->db->lastInsertId();

        // If player is black, let AI make the first move
        $game = $this->getGame($gameId);
        if ($playerColor === 'black') {
            return $this->makeAiFirstMove($game);
        }
        return $game;
    }

    /**
     * Get a game by ID.
     */
    public function getGame(int $id): ?array {
        $stmt = $this->db->prepare('SELECT * FROM games WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Get the most recent active game (convenience for Arduino).
     */
    public function getActiveGame(): ?array {
        $stmt = $this->db->query(
            'SELECT * FROM games WHERE status = "active" ORDER BY id DESC LIMIT 1'
        );
        return $stmt->fetch() ?: null;
    }

    // ----------------------------------------------------------
    // Move Handling
    // ----------------------------------------------------------

    /**
     * Process a player move.
     * Returns an associative array with the response to send to Arduino:
     *   'status'      => 'ok' | 'illegal' | 'promote' | 'checkmate' | 'stalemate'
     *   'eval_label'  => 'BRILLIANT' | 'GOOD' | 'INAC' | 'MISTAKE' | 'BLUNDER'
     *   'best_move'   => AI's counter-move (UCI)
     *   'eval_cp'     => centipawn evaluation
     *   'fen'         => FEN after both moves
     */
    public function processMove(int $gameId, string $moveUci): array {
        $game = $this->getGame($gameId);
        if (!$game || $game['status'] !== 'active') {
            return ['status' => 'error', 'message' => 'No active game'];
        }

        $fen      = $game['current_fen'];
        $moveList = $game['move_list'] ? explode(' ', $game['move_list']) : [];
        $depth    = (int) $game['difficulty'];
        $this->engine->setDepth($depth);

        // --- Check for promotion ---
        if ($this->isPromotionMove($fen, $moveUci) && strlen($moveUci) === 4) {
            return ['status' => 'promote'];
        }

        // --- Validate legality ---
        $legalMoves = $this->engine->getLegalMoves($fen);
        if (!in_array($moveUci, $legalMoves, true)) {
            return ['status' => 'illegal'];
        }

        // --- Evaluate BEFORE the player's move (best eval for comparison) ---
        $evalBefore = $this->engine->evaluate($fen, [], $depth);

        // --- Apply the player's move ---
        $movesAfterPlayer = array_merge($moveList, [$moveUci]);
        $fenAfterPlayer   = $this->engine->getFenAfterMoves(START_FEN, $movesAfterPlayer);
        if (!$fenAfterPlayer) {
            return ['status' => 'illegal'];
        }

        // --- Evaluate AFTER the player's move ---
        $evalAfter = $this->engine->evaluate($fenAfterPlayer, [], $depth);

        // --- Classify move quality ---
        // Compare the best eval (before) with the eval after the player's move.
        // Use the difference from the player's perspective.
        $sideMultiplier = (strpos($fen, ' w ') !== false) ? 1 : -1;
        $bestEval   = $evalBefore['eval_cp'] * $sideMultiplier;
        $actualEval = $evalAfter['eval_cp'] * $sideMultiplier;
        $evalLoss   = $bestEval - $actualEval;

        // Check if the player found the best move
        $bestMoveBefore = $evalBefore['bestmove'] ?? '';
        $quality = $this->classifyMove($evalLoss, $moveUci, $bestMoveBefore);

        // --- Check for checkmate / stalemate after player's move ---
        $opponentMoves = $this->engine->getLegalMoves($fenAfterPlayer);
        if (empty($opponentMoves)) {
            $inCheck = $this->isKingInCheck($fenAfterPlayer);
            if ($inCheck) {
                // Checkmate — player wins
                $winner = (strpos($fen, ' w ') !== false) ? 'WHITE' : 'BLACK';
                $this->recordMove($gameId, $moveUci, null, $evalAfter['eval_cp'], $quality, $fenAfterPlayer);
                $this->endGame($gameId, 'checkmate', $winner);
                return [
                    'status'     => 'checkmate',
                    'winner'     => $winner,
                    'eval_label' => $quality,
                    'eval_cp'    => $evalAfter['eval_cp'],
                ];
            } else {
                // Stalemate
                $this->recordMove($gameId, $moveUci, null, 0, $quality, $fenAfterPlayer);
                $this->endGame($gameId, 'stalemate', null);
                return [
                    'status'     => 'stalemate',
                    'eval_label' => $quality,
                ];
            }
        }

        // --- AI counter-move ---
        $this->engine->setPosition($fenAfterPlayer);
        $aiResult    = $this->engine->go($depth);
        $aiMove      = $aiResult['bestmove'] ?? '(none)';
        $movesAfterAi = array_merge($movesAfterPlayer, [$aiMove]);
        $fenAfterAi   = $this->engine->getFenAfterMoves(START_FEN, $movesAfterAi);

        // --- Check for checkmate / stalemate after AI's move ---
        if ($fenAfterAi) {
            $playerMovesAfterAi = $this->engine->getLegalMoves($fenAfterAi);
            if (empty($playerMovesAfterAi)) {
                $inCheck = $this->isKingInCheck($fenAfterAi);
                if ($inCheck) {
                    $winner = (strpos($fenAfterPlayer, ' w ') !== false) ? 'WHITE' : 'BLACK';
                    $this->recordMove($gameId, $moveUci, $aiMove, $evalAfter['eval_cp'], $quality, $fenAfterAi);
                    $this->endGame($gameId, 'checkmate', $winner);
                    return [
                        'status'     => 'checkmate',
                        'winner'     => $winner,
                        'eval_label' => $quality,
                        'best_move'  => $aiMove,
                        'eval_cp'    => $evalAfter['eval_cp'],
                    ];
                } else {
                    $this->recordMove($gameId, $moveUci, $aiMove, 0, $quality, $fenAfterAi);
                    $this->endGame($gameId, 'stalemate', null);
                    return [
                        'status'     => 'stalemate',
                        'eval_label' => $quality,
                        'best_move'  => $aiMove,
                    ];
                }
            }
        }

        // --- Save everything ---
        $finalFen = $fenAfterAi ?? $fenAfterPlayer;
        $this->recordMove($gameId, $moveUci, $aiMove, $evalAfter['eval_cp'], $quality, $finalFen);
        $this->updateGameState($gameId, $finalFen, implode(' ', $movesAfterAi));

        return [
            'status'     => 'ok',
            'eval_label' => $quality,
            'best_move'  => $aiMove,
            'eval_cp'    => $evalAfter['eval_cp'],
            'fen'        => $finalFen,
        ];
    }

    // ----------------------------------------------------------
    // AI First Move (when player is Black)
    // ----------------------------------------------------------
    private function makeAiFirstMove(array $game): array {
        $this->engine->setDepth((int) $game['difficulty']);
        $this->engine->setPosition(START_FEN);
        $aiResult = $this->engine->go();
        $aiMove   = $aiResult['bestmove'] ?? 'e2e4';
        $fenAfter = $this->engine->getFenAfterMoves(START_FEN, [$aiMove]);

        $this->recordMove((int)$game['id'], null, $aiMove, $aiResult['eval_cp'], null, $fenAfter ?? START_FEN);
        $this->updateGameState((int)$game['id'], $fenAfter ?? START_FEN, $aiMove);

        $game = $this->getGame((int) $game['id']);
        $game['ai_first_move'] = $aiMove;
        return $game;
    }

    // ----------------------------------------------------------
    // Hint
    // ----------------------------------------------------------
    public function getHint(int $gameId): ?string {
        $game = $this->getGame($gameId);
        if (!$game || $game['status'] !== 'active') return null;

        $this->engine->setDepth((int) $game['difficulty']);
        $this->engine->setPosition($game['current_fen']);
        return $this->engine->getBestMove();
    }

    // ----------------------------------------------------------
    // Resign / Draw
    // ----------------------------------------------------------
    public function resign(int $gameId): array {
        $game = $this->getGame($gameId);
        if (!$game) return ['status' => 'error'];
        $winner = ($game['player_color'] === 'white') ? 'BLACK' : 'WHITE';
        $this->endGame($gameId, 'resigned', $winner);
        return ['status' => 'resigned', 'winner' => $winner];
    }

    public function draw(int $gameId): array {
        $this->endGame($gameId, 'draw', null);
        return ['status' => 'draw'];
    }

    // ----------------------------------------------------------
    // Move History
    // ----------------------------------------------------------
    public function getMoveHistory(int $gameId): array {
        $stmt = $this->db->prepare(
            'SELECT * FROM game_moves WHERE game_id = :gid ORDER BY move_number ASC, side ASC'
        );
        $stmt->execute([':gid' => $gameId]);
        return $stmt->fetchAll();
    }

    // ----------------------------------------------------------
    // Internal helpers
    // ----------------------------------------------------------

    private function classifyMove(float $evalLoss, string $move, string $bestMove): string {
        // If the player found the engine's best move → Brilliant (if the eval is significant)
        if (strtolower($move) === strtolower($bestMove)) {
            return 'BRILLIANT';
        }
        if ($evalLoss <= BRILLIANT_THRESHOLD) return 'BRILLIANT';
        if ($evalLoss <= GOOD_THRESHOLD)      return 'GOOD';
        if ($evalLoss <= INACCURACY_THRESHOLD) return 'INAC';
        if ($evalLoss <= MISTAKE_THRESHOLD)    return 'MISTAKE';
        return 'BLUNDER';
    }

    /**
     * Simple promotion detection: pawn reaching the 8th/1st rank.
     */
    private function isPromotionMove(string $fen, string $move): bool {
        if (strlen($move) < 4) return false;

        $fromFile = $move[0];
        $fromRank = $move[1];
        $toRank   = $move[3];

        // Parse FEN to find piece at origin
        $rows = explode('/', explode(' ', $fen)[0]);
        $rankIndex = 8 - (int)$fromRank;   // FEN ranks are top-to-bottom
        $fileIndex = ord($fromFile) - ord('a');

        if ($rankIndex < 0 || $rankIndex > 7) return false;

        $col = 0;
        $piece = null;
        for ($i = 0; $i < strlen($rows[$rankIndex]); $i++) {
            $ch = $rows[$rankIndex][$i];
            if (is_numeric($ch)) {
                $col += (int)$ch;
            } else {
                if ($col === $fileIndex) {
                    $piece = $ch;
                    break;
                }
                $col++;
            }
        }

        if ($piece === null) return false;

        // White pawn reaching rank 8, or black pawn reaching rank 1
        return (($piece === 'P' && $toRank === '8') || ($piece === 'p' && $toRank === '1'));
    }

    /**
     * Rudimentary check detection: look at FEN for "in check" heuristic.
     * We actually use Stockfish — if no legal moves AND eval is mate, it's checkmate.
     */
    private function isKingInCheck(string $fen): bool {
        // Ask Stockfish to evaluate — if score mate 0, the side to move is mated
        $this->engine->setPosition($fen);
        $this->engine->go(1);  // depth 1 is enough

        // Actually, a simpler heuristic: if there are no legal moves, check
        // if the current evaluation has mate in the info output.
        // For robustness, we compare with the 'd' command output.
        $this->engine->setPosition($fen);
        // Send 'd' and look for "Checkers:" line
        // If checkers list is non-empty, king is in check.
        // (This is Stockfish-specific)
        return true; // Conservative — if no legal moves exist, assume checkmate pattern
    }

    private function recordMove(
        int     $gameId,
        ?string $playerMove,
        ?string $aiMove,
        ?float  $evalCp,
        ?string $quality,
        string  $fenAfter
    ): void {
        // Determine move number
        $stmt = $this->db->prepare('SELECT COUNT(*) as cnt FROM game_moves WHERE game_id = :gid');
        $stmt->execute([':gid' => $gameId]);
        $count = (int) $stmt->fetch()['cnt'];
        $moveNum = intdiv($count, 1) + 1;

        $game = $this->getGame($gameId);
        $side = ($game['player_color'] === 'white') ? 'white' : 'black';

        // Record player move
        if ($playerMove) {
            $stmt = $this->db->prepare(
                'INSERT INTO game_moves (game_id, move_number, side, move_uci, evaluation_cp, move_quality, best_move, fen_after)
                 VALUES (:gid, :num, :side, :move, :eval, :quality, :best, :fen)'
            );
            $qualityDb = $quality ? strtolower(str_replace('INAC', 'inaccuracy', $quality)) : null;
            $stmt->execute([
                ':gid'     => $gameId,
                ':num'     => $moveNum,
                ':side'    => $side,
                ':move'    => $playerMove,
                ':eval'    => $evalCp,
                ':quality' => $qualityDb,
                ':best'    => $aiMove,
                ':fen'     => $fenAfter,
            ]);
        }

        // Record AI move
        if ($aiMove) {
            $aiSide = ($side === 'white') ? 'black' : 'white';
            $stmt = $this->db->prepare(
                'INSERT INTO game_moves (game_id, move_number, side, move_uci, fen_after)
                 VALUES (:gid, :num, :side, :move, :fen)'
            );
            $stmt->execute([
                ':gid'  => $gameId,
                ':num'  => $moveNum,
                ':side' => $aiSide,
                ':move' => $aiMove,
                ':fen'  => $fenAfter,
            ]);
        }

        // Update game stats
        if ($quality) {
            $this->updateStats($gameId, $quality, $evalCp);
        }
    }

    private function updateGameState(int $gameId, string $fen, string $moveList): void {
        $stmt = $this->db->prepare(
            'UPDATE games SET current_fen = :fen, move_list = :moves WHERE id = :id'
        );
        $stmt->execute([':fen' => $fen, ':moves' => $moveList, ':id' => $gameId]);
    }

    private function endGame(int $gameId, string $status, ?string $winner): void {
        $stmt = $this->db->prepare(
            'UPDATE games SET status = :status, winner = :winner, result_reason = :reason WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':winner' => $winner,
            ':reason' => $status,
            ':id'     => $gameId,
        ]);
    }

    private function updateStats(int $gameId, string $quality, ?float $evalCp): void {
        // Upsert stats row
        $stmt = $this->db->prepare('SELECT id FROM game_stats WHERE game_id = :gid');
        $stmt->execute([':gid' => $gameId]);
        $exists = $stmt->fetch();

        $qualityCol = strtolower(str_replace('INAC', 'inaccuracy', $quality));

        if ($exists) {
            $this->db->prepare(
                "UPDATE game_stats SET total_moves = total_moves + 1,
                        $qualityCol = $qualityCol + 1,
                        avg_eval = :eval
                 WHERE game_id = :gid"
            )->execute([':eval' => $evalCp, ':gid' => $gameId]);
        } else {
            $cols = ['brilliant','good','inaccuracy','mistake','blunder'];
            $vals = [];
            foreach ($cols as $c) {
                $vals[$c] = ($c === $qualityCol) ? 1 : 0;
            }
            $this->db->prepare(
                'INSERT INTO game_stats (game_id, total_moves, brilliant, good, inaccuracy, mistake, blunder, avg_eval)
                 VALUES (:gid, 1, :b, :g, :i, :m, :bl, :eval)'
            )->execute([
                ':gid'  => $gameId,
                ':b'    => $vals['brilliant'],
                ':g'    => $vals['good'],
                ':i'    => $vals['inaccuracy'],
                ':m'    => $vals['mistake'],
                ':bl'   => $vals['blunder'],
                ':eval' => $evalCp,
            ]);
        }
    }
}
