#!/usr/bin/env python3
"""
============================================================
ChessBot Arena — Serial Bridge
============================================================
Bridges the Arduino's serial protocol with the PHP web API.

  Arduino  <--Serial-->  This Script  <--HTTP-->  PHP Backend

Requirements:
    pip install pyserial requests

Usage:
    python serial_bridge.py                     # auto-detect COM port
    python serial_bridge.py --port COM3         # specify port
    python serial_bridge.py --port COM3 --baud 9600 --url http://localhost/chessbot-arena/api
============================================================
"""

import sys
import time
import json
import argparse
import serial
import serial.tools.list_ports
import requests

# ── Defaults ──────────────────────────────────────────────
DEFAULT_BAUD = 9600
DEFAULT_API  = 'http://localhost/chessbot-arena/api'

# ── Global State ──────────────────────────────────────────
game_id = None
ser     = None
api_url = DEFAULT_API


def log(msg):
    ts = time.strftime('%H:%M:%S')
    print(f'[{ts}] {msg}')


# ============================================================
# Serial helpers
# ============================================================
def find_arduino_port():
    """Auto-detect the first Arduino serial port."""
    ports = serial.tools.list_ports.comports()
    for p in ports:
        desc = (p.description or '').lower()
        if 'arduino' in desc or 'ch340' in desc or 'usb serial' in desc or 'usbserial' in desc:
            return p.device
    # Fallback: return first available port
    if ports:
        return ports[0].device
    return None


def send_to_arduino(msg):
    """Send a line to Arduino via serial."""
    if ser and ser.is_open:
        line = msg.strip() + '\n'
        ser.write(line.encode('utf-8'))
        log(f'  >> Arduino: {msg.strip()}')


# ============================================================
# HTTP helpers
# ============================================================
def api_post(endpoint, data=None):
    """POST JSON to a PHP API endpoint."""
    try:
        url = f'{api_url}/{endpoint}'
        r = requests.post(url, json=data or {}, timeout=30)
        return r.json()
    except Exception as e:
        log(f'  !! API error ({endpoint}): {e}')
        return None


def api_get(endpoint, params=None):
    """GET from a PHP API endpoint."""
    try:
        url = f'{api_url}/{endpoint}'
        r = requests.get(url, params=params or {}, timeout=15)
        return r.json()
    except Exception as e:
        log(f'  !! API error ({endpoint}): {e}')
        return None


# ============================================================
# Command handlers — Arduino → Server
# ============================================================
def handle_start(payload):
    """
    Arduino sends: START:difficulty,timer,increment,W/B
    e.g. START:5,10,0,W
    """
    global game_id
    parts = payload.split(',')
    if len(parts) < 4:
        log('  !! Malformed START payload')
        return

    difficulty   = int(parts[0])
    timer        = int(parts[1])
    increment    = int(parts[2])
    player_color = 'white' if parts[3].strip().upper() == 'W' else 'black'

    data = api_post('start.php', {
        'difficulty':   difficulty,
        'timer':        timer,
        'increment':    increment,
        'player_color': player_color,
    })

    if data and data.get('status') == 'ok':
        game_id = data['game_id']
        log(f'  Game #{game_id} started (depth={difficulty}, timer={timer}m, color={player_color})')
        # If AI moves first (player is black), send the AI move
        if data.get('ai_first_move'):
            ai = data['ai_first_move'].upper()
            send_to_arduino(f'BEST:{ai}')
    else:
        log('  !! Failed to start game')


def handle_move(payload):
    """
    Arduino sends: MOVE:e2e4
    """
    global game_id
    if game_id is None:
        log('  !! No active game, ignoring move')
        send_to_arduino('ILLEGAL')
        return

    move = payload.strip().lower()
    data = api_post('move.php', {
        'game_id': game_id,
        'move':    move,
    })

    if not data:
        send_to_arduino('ILLEGAL')
        return

    status = data.get('status', '')

    if status == 'illegal':
        send_to_arduino('ILLEGAL')

    elif status == 'promote':
        send_to_arduino('PROMOTE')

    elif status == 'ok':
        eval_label = data.get('eval_label', 'GOOD')
        best_move  = data.get('best_move', '').upper()
        send_to_arduino(f'EVAL:{eval_label}')
        # Small delay so Arduino can process the EVAL animation before BEST
        time.sleep(0.1)
        send_to_arduino(f'BEST:{best_move}')

    elif status == 'checkmate':
        eval_label = data.get('eval_label')
        best_move  = data.get('best_move', '')
        winner     = data.get('winner', 'WHITE')
        if eval_label:
            send_to_arduino(f'EVAL:{eval_label}')
            time.sleep(0.1)
        if best_move:
            send_to_arduino(f'BEST:{best_move.upper()}')
            time.sleep(0.1)
        send_to_arduino(f'CHECKMATE:{winner}')

    elif status == 'stalemate':
        eval_label = data.get('eval_label')
        if eval_label:
            send_to_arduino(f'EVAL:{eval_label}')
            time.sleep(0.1)
        send_to_arduino('STALEMATE')


def handle_hint():
    """Arduino sends: HINT"""
    if game_id is None:
        return
    data = api_get('hint.php', {'game_id': game_id})
    if data and data.get('hint'):
        hint = data['hint'].upper()
        send_to_arduino(f'HINT:{hint}')


def handle_resign():
    """Arduino sends: RESIGN"""
    if game_id is None:
        return
    data = api_post('resign.php', {'game_id': game_id})
    if data:
        winner = data.get('winner', 'BLACK')
        send_to_arduino(f'CHECKMATE:{winner}')


def handle_draw():
    """Arduino sends: DRAW"""
    if game_id is None:
        return
    api_post('draw.php', {'game_id': game_id})
    send_to_arduino('STALEMATE')  # Reuse stalemate message for draw


def handle_depth(payload):
    """Arduino sends: DEPTH:5"""
    if game_id is None:
        return
    depth = int(payload.strip())
    api_post('depth.php', {'game_id': game_id, 'depth': depth})
    log(f'  Depth set to {depth}')


# ============================================================
# Message router
# ============================================================
def process_line(line):
    """Route an incoming serial line to the appropriate handler."""
    line = line.strip()
    if not line:
        return

    log(f'  << Arduino: {line}')

    if line.startswith('START:'):
        handle_start(line[6:])
    elif line.startswith('MOVE:'):
        handle_move(line[5:])
    elif line == 'HINT':
        handle_hint()
    elif line == 'RESIGN':
        handle_resign()
    elif line == 'DRAW':
        handle_draw()
    elif line.startswith('DEPTH:'):
        handle_depth(line[6:])
    else:
        log(f'  ?? Unknown command: {line}')


# ============================================================
# Main loop
# ============================================================
def main():
    global ser, api_url

    parser = argparse.ArgumentParser(description='ChessBot Arena — Serial Bridge')
    parser.add_argument('--port', type=str, default=None, help='Serial port (e.g. COM3)')
    parser.add_argument('--baud', type=int, default=DEFAULT_BAUD, help='Baud rate (default: 9600)')
    parser.add_argument('--url',  type=str, default=DEFAULT_API, help='PHP API base URL')
    args = parser.parse_args()

    api_url = args.url.rstrip('/')

    # Find port
    port = args.port or find_arduino_port()
    if not port:
        print('ERROR: No serial port found. Connect Arduino and retry, or use --port.')
        sys.exit(1)

    log(f'ChessBot Arena — Serial Bridge')
    log(f'  Port : {port} @ {args.baud} baud')
    log(f'  API  : {api_url}')
    log(f'  Waiting for Arduino...')

    # Open serial
    try:
        ser = serial.Serial(port, args.baud, timeout=0.1)
        time.sleep(2)  # Wait for Arduino to reset after serial open
        log('  Serial connection established!')
    except Exception as e:
        print(f'ERROR: Cannot open {port}: {e}')
        sys.exit(1)

    # Test API connection
    try:
        r = requests.get(f'{api_url}/status.php', timeout=5)
        log('  API connection OK')
    except Exception:
        log('  !! WARNING: Cannot reach API. Make sure XAMPP/Apache is running.')

    log('  Bridge is running. Press Ctrl+C to stop.\n')

    # Main read loop
    buffer = ''
    try:
        while True:
            if ser.in_waiting > 0:
                data = ser.read(ser.in_waiting).decode('utf-8', errors='replace')
                buffer += data
                while '\n' in buffer:
                    line, buffer = buffer.split('\n', 1)
                    process_line(line)
            else:
                time.sleep(0.01)
    except KeyboardInterrupt:
        log('\nShutting down bridge...')
    finally:
        if ser and ser.is_open:
            ser.close()
        log('Done.')


if __name__ == '__main__':
    main()
