-- ============================================================
-- ChessBot Arena — Database Schema
-- Run this file in MySQL/phpMyAdmin to create the database.
-- ============================================================

CREATE DATABASE IF NOT EXISTS chessbot_arena
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE chessbot_arena;

-- -----------------------------------------------------------
-- games — one row per game session
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS games (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    status           ENUM('active','checkmate','stalemate','resigned','draw','timeout')
                       DEFAULT 'active',
    player_color     ENUM('white','black') DEFAULT 'white',
    difficulty       INT         DEFAULT 5,
    timer_minutes    INT         DEFAULT 10,
    increment_seconds INT        DEFAULT 0,
    current_fen      VARCHAR(255) DEFAULT 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1',
    move_list        TEXT        DEFAULT NULL,      -- space-separated UCI moves for Stockfish "position startpos moves …"
    winner           VARCHAR(10) DEFAULT NULL,
    result_reason    VARCHAR(50) DEFAULT NULL,
    created_at       TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -----------------------------------------------------------
-- game_moves — one row per half-move (ply)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS game_moves (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    game_id       INT          NOT NULL,
    move_number   INT          NOT NULL,
    side          ENUM('white','black') NOT NULL,
    move_uci      VARCHAR(10)  NOT NULL,       -- e.g. e2e4, e7e8q
    move_san      VARCHAR(10)  DEFAULT NULL,    -- e.g. e4, Nf3  (optional, populated by engine)
    evaluation_cp FLOAT        DEFAULT NULL,    -- centipawn evaluation AFTER this move
    move_quality  ENUM('brilliant','good','inaccuracy','mistake','blunder') DEFAULT NULL,
    best_move     VARCHAR(10)  DEFAULT NULL,    -- Stockfish best response
    fen_after     VARCHAR(255) NOT NULL,
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE,
    INDEX idx_game_move (game_id, move_number)
) ENGINE=InnoDB;

-- -----------------------------------------------------------
-- game_stats — aggregated statistics (optional analytics)
-- -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS game_stats (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    game_id        INT          NOT NULL,
    total_moves    INT          DEFAULT 0,
    brilliant      INT          DEFAULT 0,
    good           INT          DEFAULT 0,
    inaccuracy     INT          DEFAULT 0,
    mistake        INT          DEFAULT 0,
    blunder        INT          DEFAULT 0,
    avg_eval       FLOAT        DEFAULT NULL,
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
) ENGINE=InnoDB;
