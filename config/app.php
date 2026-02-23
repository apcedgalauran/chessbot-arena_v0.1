<?php
// ============================================================
// ChessBot Arena — Application Configuration
// ============================================================

// Path to the Stockfish executable.
// Download from https://stockfishchess.org/download/
// Place the .exe in the project root or set an absolute path.
define('STOCKFISH_PATH', __DIR__ . '/../stockfish/stockfish.exe');

// Default engine search depth (1-20).  Overridden per-game by Arduino.
define('DEFAULT_DEPTH', 5);

// Thresholds for move-quality classification (centipawn loss).
// eval_loss = best_eval - actual_eval  (from the side-to-move perspective)
define('BRILLIANT_THRESHOLD',   10);   //  0 .. 10   → Brilliant
define('GOOD_THRESHOLD',        50);   // 10 .. 50   → Good
define('INACCURACY_THRESHOLD', 100);   // 50 .. 100  → Inaccuracy
define('MISTAKE_THRESHOLD',    200);   // 100 .. 200 → Mistake
                                        // > 200      → Blunder

// Starting FEN
define('START_FEN', 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1');

// CORS — allow the frontend (and Arduino WiFi) to call the API
define('CORS_ORIGIN', '*');
