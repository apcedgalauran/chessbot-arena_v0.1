# ChessBot Arena — Full Stack Web Application

> Physical Chess Interface with AI Analysis powered by Stockfish

## Overview

ChessBot Arena bridges the gap between physical chess play and digital AI analysis. Players input moves via a 4×4 matrix keypad connected to an Arduino Uno R4 WiFi, and the system provides real-time move evaluation and Stockfish counter-moves displayed on I2C LCD screens — plus a full web dashboard.

## Tech Stack

| Layer    | Technology                         |
|----------|------------------------------------|
| Frontend | HTML, Tailwind CSS, JavaScript     |
| Backend  | PHP 7.4+                           |
| Database | MySQL 5.7+                         |
| AI       | Stockfish Chess Engine (UCI)       |
| Hardware | Arduino Uno R4 WiFi, 4×4 Keypad, 2× I2C LCD 16×2 |
| Hosting  | Localhost (XAMPP)                   |
| Bridge   | Python 3 (pyserial + requests)     |

## Project Structure

```
chessbot-arena/
├── api/                    # PHP REST API endpoints
│   ├── _bootstrap.php      # Shared setup (CORS, JSON helpers)
│   ├── start.php           # POST — Start a new game
│   ├── move.php            # POST — Submit a player move
│   ├── status.php          # GET  — Current game state
│   ├── hint.php            # GET  — Get Stockfish hint
│   ├── resign.php          # POST — Resign game
│   ├── draw.php            # POST — Agree to draw
│   ├── depth.php           # POST — Change engine depth
│   ├── history.php         # GET  — Move history
│   └── games.php           # GET  — List past games
├── config/
│   ├── app.php             # Stockfish path, thresholds
│   └── database.php        # MySQL connection settings
├── lib/
│   ├── StockfishEngine.php # Stockfish UCI protocol wrapper
│   └── ChessGame.php       # Game manager (validation, AI, DB)
├── assets/
│   ├── css/style.css       # Custom styles
│   └── js/app.js           # Frontend application logic
├── database/
│   └── schema.sql          # MySQL table definitions
├── stockfish/
│   └── stockfish.exe       # ← Place Stockfish binary here
├── index.php               # Web dashboard (main page)
├── serial_bridge.py        # Arduino ↔ API serial bridge
├── chessbot.ino            # Arduino firmware (reference)
├── .htaccess               # Apache URL rewriting
└── README.md               # This file
```

## Setup Instructions

### 1. Prerequisites

- **XAMPP** installed and running (Apache + MySQL)
- **Stockfish** chess engine — [download here](https://stockfishchess.org/download/)
- **Python 3.8+** with `pyserial` and `requests` packages
- **Arduino IDE** for uploading firmware

### 2. Database Setup

1. Open **phpMyAdmin** at `http://localhost/phpmyadmin`
2. Import or run `database/schema.sql`:
   - Click **Import** → choose `schema.sql` → **Go**
   - Or run in MySQL CLI: `mysql -u root < database/schema.sql`

This creates the `chessbot_arena` database with three tables:
- `games` — game sessions
- `game_moves` — move history with evaluations
- `game_stats` — aggregated quality statistics

### 3. Stockfish Setup

1. Download Stockfish from https://stockfishchess.org/download/
2. Extract and place the executable at:
   ```
   chessbot-arena/stockfish/stockfish.exe
   ```
3. (Optional) Edit `config/app.php` to change the path if needed

### 4. Deploy to XAMPP

Copy or symlink the `chessbot-arena` folder into XAMPP's htdocs:

```
C:\xampp\htdocs\chessbot-arena\
```

Then open: **http://localhost/chessbot-arena/**

### 5. Arduino Setup

1. Open `chessbot.ino` in Arduino IDE
2. Install required libraries:
   - `LiquidCrystal_I2C`
   - `Keypad`
3. Connect hardware:
   - 4×4 Keypad to pins 2-9
   - I2C LCD(s) to SDA/SCL (A4/A5)
4. Upload the sketch

### 6. Serial Bridge

The bridge script connects the Arduino's serial output to the PHP API:

```bash
# Install Python dependencies
pip install pyserial requests

# Run with auto-detect
python serial_bridge.py

# Or specify port
python serial_bridge.py --port COM3 --baud 9600

# Custom API URL
python serial_bridge.py --port COM3 --url http://localhost/chessbot-arena/api
```

## System Flow

```
┌──────────┐   Serial    ┌──────────────┐    HTTP     ┌──────────┐   UCI    ┌───────────┐
│  Arduino  │ ──────────> │ serial_bridge │ ─────────> │ PHP API  │ ──────> │ Stockfish │
│  Keypad   │ <────────── │   (Python)    │ <───────── │ (XAMPP)  │ <────── │  Engine   │
│  2× LCD   │             └──────────────┘             │  MySQL   │         └───────────┘
└──────────┘                                           └──────────┘
                                                            │
                                                            ▼
                                                     ┌──────────────┐
                                                     │  Web Dashboard│
                                                     │  (Browser)    │
                                                     └──────────────┘
```

### Communication Protocol (Arduino ↔ Bridge)

**Arduino → Server:**
| Command          | Example            | Description              |
|------------------|--------------------|--------------------------|
| `START:d,t,i,C`  | `START:5,10,0,W`   | Start game               |
| `MOVE:xxxx`      | `MOVE:e2e4`        | Submit player move       |
| `HINT`           | `HINT`             | Request best move hint   |
| `RESIGN`         | `RESIGN`           | Resign current game      |
| `DRAW`           | `DRAW`             | Offer draw               |
| `DEPTH:n`        | `DEPTH:8`          | Change engine difficulty  |

**Server → Arduino:**
| Response             | Example              | Description                       |
|----------------------|----------------------|-----------------------------------|
| `EVAL:label`         | `EVAL:BRILLIANT`     | Move quality classification       |
| `BEST:move`          | `BEST:NF3`           | AI counter-move                   |
| `ILLEGAL`            | `ILLEGAL`            | Move was not legal                |
| `PROMOTE`            | `PROMOTE`            | Pawn promotion needed             |
| `CHECKMATE:side`     | `CHECKMATE:WHITE`    | Game over by checkmate            |
| `STALEMATE`          | `STALEMATE`          | Game drawn by stalemate           |
| `HINT:move`          | `HINT:E2E4`          | Hint response                     |

### Move Quality Classification

| Quality    | Centipawn Loss | Emoticon  | LCD Display   |
|------------|----------------|-----------|---------------|
| Brilliant  | 0 – 10 cp     | `(@_@)`   | `Brilliant!`  |
| Good       | 10 – 50 cp    | `(^_^)`   | `Good!`       |
| Inaccuracy | 50 – 100 cp   | `(._o)`   | `Inaccuracy`  |
| Mistake    | 100 – 200 cp  | `(T_T)`   | `Mistake..`   |
| Blunder    | > 200 cp      | `(X_X)`   | `Blunder!!!`  |

## API Reference

All endpoints return JSON. Base URL: `http://localhost/chessbot-arena/api/`

### POST `/api/start.php`
Start a new game.
```json
{ "difficulty": 5, "timer": 10, "increment": 0, "player_color": "white" }
```

### POST `/api/move.php`
Submit a move.
```json
{ "game_id": 1, "move": "e2e4" }
```
Response:
```json
{
  "status": "ok",
  "eval_label": "GOOD",
  "best_move": "e7e5",
  "eval_cp": 30,
  "fen": "rnbqkbnr/pppp1ppp/8/4p3/4P3/8/PPPP1PPP/RNBQKBNR w KQkq e6 0 2"
}
```

### GET `/api/status.php?game_id=1`
Get full game state, moves, and stats.

### GET `/api/hint.php?game_id=1`
Get Stockfish hint for current position.

### GET `/api/history.php?game_id=1`
Get full move history with evaluations.

### POST `/api/resign.php`
```json
{ "game_id": 1 }
```

### POST `/api/draw.php`
```json
{ "game_id": 1 }
```

## Web Dashboard Features

- **Live chess board** rendered from FEN with Unicode pieces
- **Move input** via text box (UCI notation)
- **Evaluation bar** showing position advantage
- **Move quality emoticons** matching Arduino LCD animations
- **AI response display** showing Stockfish's counter-move
- **Move history table** with evaluation and quality per move
- **Evaluation graph** tracking position changes over the game
- **Game controls** — New Game, Hint, Resign, Draw
- **Past games list** with click to review
- **Real-time timers** with increment support
- **Responsive design** — works on desktop and mobile

## Configuration

Edit `config/app.php` for:
- Stockfish binary path
- Default search depth
- Move quality thresholds (centipawn loss boundaries)

Edit `config/database.php` for:
- MySQL host, port, credentials
- Database name

## Team

| Member               | Role                   |
|----------------------|------------------------|
| Fredriech Martin H. Roxas | Hardware / Frontend |
| Ezekiel D. Galauran | Hardware / Backend / AI |

---

**ChessBot Arena** — *Embedded Systems Final Project*
