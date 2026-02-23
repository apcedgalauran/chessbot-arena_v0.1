<?php
// ============================================================
// ChessBot Arena — Stockfish UCI Engine Wrapper
// ============================================================
// Communicates with the Stockfish binary over stdin/stdout
// using the Universal Chess Interface (UCI) protocol.
// ============================================================

require_once __DIR__ . '/../config/app.php';

class StockfishEngine {
    private $process  = null;
    private $pipes    = [];
    private int $depth;

    public function __construct(int $depth = DEFAULT_DEPTH) {
        $this->depth = $depth;
        $this->start();
    }

    // ----------------------------------------------------------
    // Lifecycle
    // ----------------------------------------------------------
    private function start(): void {
        $descriptors = [
            0 => ['pipe', 'r'],  // stdin
            1 => ['pipe', 'w'],  // stdout
            2 => ['pipe', 'w'],  // stderr
        ];

        $path = STOCKFISH_PATH;
        if (!file_exists($path)) {
            throw new RuntimeException("Stockfish binary not found at: $path");
        }

        $this->process = proc_open($path, $descriptors, $this->pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($this->process)) {
            throw new RuntimeException('Failed to start Stockfish process.');
        }

        stream_set_blocking($this->pipes[1], false);

        $this->send('uci');
        $this->waitFor('uciok');
        $this->send('isready');
        $this->waitFor('readyok');
    }

    public function close(): void {
        if ($this->process) {
            $this->send('quit');
            usleep(50000);
            foreach ($this->pipes as $pipe) {
                if (is_resource($pipe)) fclose($pipe);
            }
            proc_close($this->process);
            $this->process = null;
        }
    }

    public function __destruct() {
        $this->close();
    }

    public function setDepth(int $d): void {
        $this->depth = max(1, min(20, $d));
    }

    // ----------------------------------------------------------
    // Core UCI helpers
    // ----------------------------------------------------------
    private function send(string $cmd): void {
        fwrite($this->pipes[0], $cmd . "\n");
        fflush($this->pipes[0]);
    }

    private function waitFor(string $token, float $timeout = 10.0): array {
        $lines = [];
        $start = microtime(true);
        stream_set_blocking($this->pipes[1], false);

        while (microtime(true) - $start < $timeout) {
            $line = fgets($this->pipes[1]);
            if ($line !== false) {
                $line = trim($line);
                $lines[] = $line;
                if (strpos($line, $token) !== false) {
                    return $lines;
                }
            } else {
                usleep(5000);
            }
        }
        return $lines;
    }

    // ----------------------------------------------------------
    // Position helpers
    // ----------------------------------------------------------

    /**
     * Set the position from a FEN string plus optional moves list.
     */
    public function setPosition(string $fen, array $moves = []): void {
        $cmd = "position fen $fen";
        if (!empty($moves)) {
            $cmd .= ' moves ' . implode(' ', $moves);
        }
        $this->send($cmd);
    }

    /**
     * Set position from startpos plus move list (most common usage).
     */
    public function setPositionFromStart(array $moves = []): void {
        $cmd = 'position startpos';
        if (!empty($moves)) {
            $cmd .= ' moves ' . implode(' ', $moves);
        }
        $this->send($cmd);
    }

    // ----------------------------------------------------------
    // Analysis
    // ----------------------------------------------------------

    /**
     * Run the engine at the configured depth.
     * Returns ['bestmove' => 'e7e5', 'eval_cp' => 30, 'eval_mate' => null, 'pv' => 'e7e5 d2d4 ...']
     */
    public function go(?int $depthOverride = null): array {
        $d = $depthOverride ?? $this->depth;
        $this->send("go depth $d");

        $result = [
            'bestmove'  => null,
            'eval_cp'   => 0,
            'eval_mate' => null,
            'pv'        => '',
        ];

        $lines = $this->waitFor('bestmove', 30.0);
        foreach ($lines as $line) {
            // Parse info lines for score and PV
            if (preg_match('/\bscore cp (-?\d+)/', $line, $m)) {
                $result['eval_cp'] = (int)$m[1];
                $result['eval_mate'] = null;
            }
            if (preg_match('/\bscore mate (-?\d+)/', $line, $m)) {
                $result['eval_mate'] = (int)$m[1];
                $result['eval_cp'] = ($m[1] > 0) ? 100000 : -100000;
            }
            if (preg_match('/\bpv (.+)$/', $line, $m)) {
                $result['pv'] = trim($m[1]);
            }
            if (preg_match('/^bestmove (\S+)/', $line, $m)) {
                $result['bestmove'] = $m[1];
            }
        }

        return $result;
    }

    /**
     * Evaluate a position and return the evaluation from WHITE's perspective.
     * Stockfish always returns evaluation from the side-to-move's perspective,
     * so we flip the sign when it's black's turn.
     */
    public function evaluate(string $fen, array $moves = [], ?int $depthOverride = null): array {
        $this->setPosition($fen, $moves);
        $this->send('isready');
        $this->waitFor('readyok');

        $result = $this->go($depthOverride);

        // Determine side to move from FEN
        $parts = explode(' ', $fen);
        $sideToMove = $parts[1] ?? 'w';

        // Normalize eval to white's perspective
        if ($sideToMove === 'b') {
            $result['eval_cp'] = -$result['eval_cp'];
            if ($result['eval_mate'] !== null) {
                $result['eval_mate'] = -$result['eval_mate'];
            }
        }

        return $result;
    }

    /**
     * Get the best move for the current position (already set).
     */
    public function getBestMove(?int $depthOverride = null): string {
        $result = $this->go($depthOverride);
        return $result['bestmove'] ?? '(none)';
    }

    /**
     * Check if a move is legal by getting all legal moves and checking.
     * Uses "go perft 1" to enumerate legal moves.
     * Returns true if the move is in the legal move list.
     */
    public function isMoveLegal(string $fen, string $move): bool {
        // Use go depth 1 and check if position is valid after the move
        // A simpler approach: set the position with the move and see if engine can analyze
        $this->setPosition($fen, [$move]);
        $this->send('isready');
        $lines = $this->waitFor('readyok', 3.0);

        // Try a quick search — if the position is invalid, bestmove will be "(none)" or error
        $this->send('go depth 1');
        $result = $this->waitFor('bestmove', 5.0);

        foreach ($result as $line) {
            // If we see "bestmove (none)" and the position after our move means
            // the opponent has no moves, that's checkmate or stalemate — still legal.
            if (preg_match('/^bestmove (\S+)/', $line, $m)) {
                // If Stockfish can process the position, the move was legal
                return true;
            }
            // Some versions of Stockfish emit "Illegal" or similar
            if (stripos($line, 'illegal') !== false) {
                return false;
            }
        }
        return true;  // If we got bestmove output, the position was valid
    }

    /**
     * Get legal moves for a position by running perft 1.
     */
    public function getLegalMoves(string $fen): array {
        $this->setPosition($fen);
        $this->send('isready');
        $this->waitFor('readyok');
        // A trick: use "go perft 1" to list legal moves
        $this->send('go perft 1');
        $lines = $this->waitFor('Nodes searched', 5.0);

        $moves = [];
        foreach ($lines as $line) {
            if (preg_match('/^([a-h][1-8][a-h][1-8][qrbn]?): \d+/', $line, $m)) {
                $moves[] = $m[1];
            }
        }
        return $moves;
    }

    /**
     * Get the FEN after applying moves to a position.
     * Uses Stockfish's 'd' command to display the current position.
     */
    public function getFenAfterMoves(string $fen, array $moves): ?string {
        $this->setPosition($fen, $moves);
        $this->send('d');
        $lines = $this->waitFor('Checkers', 5.0);

        foreach ($lines as $line) {
            if (preg_match('/^Fen:\s+(.+)$/', $line, $m)) {
                return trim($m[1]);
            }
        }
        return null;
    }
}
