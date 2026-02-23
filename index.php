<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ChessBot Arena — Dashboard</title>
    <!-- Tailwind CSS via CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'board-light': '#f0d9b5',
                        'board-dark':  '#b58863',
                        'board-hl':    '#ffff00',
                        'accent':      '#4f46e5',
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="bg-gray-900 text-gray-100 min-h-screen">

    <!-- ======== NAVBAR ======== -->
    <nav class="bg-gray-800 border-b border-gray-700 px-6 py-3 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="text-2xl">♚</span>
            <h1 class="text-xl font-bold text-white tracking-wide">ChessBot Arena</h1>
            <span class="text-xs bg-indigo-600 text-white px-2 py-0.5 rounded-full ml-2">Stockfish AI</span>
        </div>
        <div class="flex items-center gap-3">
            <span id="connectionDot" class="w-2.5 h-2.5 rounded-full bg-red-500 inline-block"></span>
            <span id="connectionLabel" class="text-xs text-gray-400">Disconnected</span>
        </div>
    </nav>

    <!-- ======== MAIN LAYOUT ======== -->
    <main class="max-w-7xl mx-auto px-4 py-6 grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- LEFT PANEL — Board + Controls -->
        <section class="lg:col-span-5 space-y-4">
            <!-- Game Info Bar -->
            <div id="gameInfoBar" class="bg-gray-800 rounded-lg p-3 flex items-center justify-between text-sm">
                <div>
                    <span class="text-gray-400">Game #</span>
                    <span id="gameIdLabel" class="font-mono text-white">—</span>
                    <span id="gameStatusBadge" class="ml-2 px-2 py-0.5 rounded text-xs font-semibold bg-gray-600">No Game</span>
                </div>
                <div class="flex gap-2 items-center">
                    <span class="text-gray-400">Depth:</span>
                    <span id="depthLabel" class="font-mono text-white">5</span>
                    <span class="text-gray-400 ml-3">Color:</span>
                    <span id="colorLabel" class="font-mono text-white">White</span>
                </div>
            </div>

            <!-- Timers -->
            <div class="grid grid-cols-2 gap-3">
                <div class="bg-gray-800 rounded-lg p-3 text-center border border-gray-700">
                    <div class="text-xs text-gray-400 mb-1">⬜ White</div>
                    <div id="timerWhite" class="text-2xl font-mono font-bold text-white">10:00</div>
                </div>
                <div class="bg-gray-800 rounded-lg p-3 text-center border border-gray-700">
                    <div class="text-xs text-gray-400 mb-1">⬛ Black</div>
                    <div id="timerBlack" class="text-2xl font-mono font-bold text-white">10:00</div>
                </div>
            </div>

            <!-- Chess Board -->
            <div id="boardContainer" class="bg-gray-800 rounded-lg p-3">
                <div id="chessBoard" class="grid grid-cols-8 aspect-square border-2 border-gray-600 rounded overflow-hidden mx-auto" style="max-width: 400px;"></div>
                <!-- File labels -->
                <div class="grid grid-cols-8 mx-auto text-center text-xs text-gray-500 mt-1" style="max-width: 400px;">
                    <span>a</span><span>b</span><span>c</span><span>d</span><span>e</span><span>f</span><span>g</span><span>h</span>
                </div>
            </div>

            <!-- Move Input (Web) -->
            <div class="bg-gray-800 rounded-lg p-4">
                <label class="block text-sm text-gray-400 mb-2">Enter Move (UCI notation, e.g. e2e4)</label>
                <div class="flex gap-2">
                    <input id="moveInput" type="text" maxlength="5" placeholder="e2e4"
                           class="flex-1 bg-gray-700 text-white border border-gray-600 rounded-lg px-3 py-2 font-mono text-lg focus:outline-none focus:ring-2 focus:ring-indigo-500"
                           autocomplete="off">
                    <button id="btnSubmitMove" onclick="submitMove()"
                            class="bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2 rounded-lg font-semibold transition">
                        Send
                    </button>
                </div>
                <p id="moveError" class="text-red-400 text-sm mt-1 hidden"></p>
            </div>

            <!-- Quick Actions -->
            <div class="flex gap-2 flex-wrap">
                <button onclick="requestHint()" class="bg-yellow-600 hover:bg-yellow-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition">
                    💡 Hint
                </button>
                <button onclick="resignGame()" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition">
                    🏳 Resign
                </button>
                <button onclick="offerDraw()" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition">
                    🤝 Draw
                </button>
                <button onclick="openNewGameModal()" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition">
                    ➕ New Game
                </button>
            </div>
        </section>

        <!-- CENTER PANEL — Evaluation + Feedback -->
        <section class="lg:col-span-3 space-y-4">
            <!-- Eval Bar -->
            <div class="bg-gray-800 rounded-lg p-4">
                <h3 class="text-sm font-semibold text-gray-400 mb-3">Evaluation</h3>
                <div class="relative bg-gray-700 rounded-full h-6 overflow-hidden">
                    <div id="evalBar" class="absolute left-0 top-0 h-full bg-white transition-all duration-500 rounded-full" style="width: 50%;"></div>
                    <div class="absolute inset-0 flex items-center justify-center text-xs font-bold text-gray-900">
                        <span id="evalText">0.0</span>
                    </div>
                </div>
            </div>

            <!-- Move Quality Feedback -->
            <div id="evalFeedback" class="bg-gray-800 rounded-lg p-6 text-center hidden">
                <div id="evalEmoticon" class="text-5xl mb-2">( ^_^ )</div>
                <div id="evalQualityLabel" class="text-xl font-bold text-green-400">Good!</div>
                <div id="evalCpLabel" class="text-sm text-gray-400 mt-1">+0.30</div>
            </div>

            <!-- AI Response -->
            <div id="aiMoveCard" class="bg-gray-800 rounded-lg p-4 hidden">
                <h3 class="text-sm font-semibold text-gray-400 mb-2">Stockfish Response</h3>
                <div class="flex items-center gap-3">
                    <span class="text-3xl">🤖</span>
                    <div>
                        <div id="aiMoveLabel" class="text-2xl font-mono font-bold text-indigo-400">Nf3</div>
                        <div class="text-xs text-gray-500">AI Counter-Move</div>
                    </div>
                </div>
            </div>

            <!-- Hint Display -->
            <div id="hintCard" class="bg-yellow-900/30 border border-yellow-700 rounded-lg p-4 hidden">
                <h3 class="text-sm font-semibold text-yellow-400 mb-1">💡 Hint</h3>
                <div id="hintLabel" class="text-xl font-mono font-bold text-yellow-300">—</div>
            </div>

            <!-- Move Quality Stats -->
            <div class="bg-gray-800 rounded-lg p-4">
                <h3 class="text-sm font-semibold text-gray-400 mb-3">Move Quality Breakdown</h3>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between items-center">
                        <span class="text-cyan-400">★ Brilliant</span>
                        <span id="statBrilliant" class="font-mono">0</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-green-400">✓ Good</span>
                        <span id="statGood" class="font-mono">0</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-yellow-400">? Inaccuracy</span>
                        <span id="statInaccuracy" class="font-mono">0</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-orange-400">✗ Mistake</span>
                        <span id="statMistake" class="font-mono">0</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-red-400">⊘ Blunder</span>
                        <span id="statBlunder" class="font-mono">0</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- RIGHT PANEL — Move History + Game List -->
        <section class="lg:col-span-4 space-y-4">
            <!-- Move History -->
            <div class="bg-gray-800 rounded-lg p-4">
                <h3 class="text-sm font-semibold text-gray-400 mb-3">Move History</h3>
                <div id="moveHistoryTable" class="max-h-80 overflow-y-auto pr-1">
                    <table class="w-full text-sm">
                        <thead class="text-gray-500 sticky top-0 bg-gray-800">
                            <tr>
                                <th class="text-left py-1 px-2 w-10">#</th>
                                <th class="text-left py-1 px-2">White</th>
                                <th class="text-left py-1 px-2">Black</th>
                                <th class="text-left py-1 px-2">Eval</th>
                                <th class="text-left py-1 px-2">Quality</th>
                            </tr>
                        </thead>
                        <tbody id="moveHistoryBody">
                            <tr><td colspan="5" class="py-4 text-center text-gray-500">No moves yet</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Evaluation Graph -->
            <div class="bg-gray-800 rounded-lg p-4">
                <h3 class="text-sm font-semibold text-gray-400 mb-3">Evaluation Graph</h3>
                <canvas id="evalChart" class="w-full" height="150"></canvas>
            </div>

            <!-- Past Games -->
            <div class="bg-gray-800 rounded-lg p-4">
                <h3 class="text-sm font-semibold text-gray-400 mb-3">Recent Games</h3>
                <div id="pastGamesList" class="space-y-2 max-h-48 overflow-y-auto">
                    <p class="text-gray-500 text-sm">No games yet.</p>
                </div>
            </div>
        </section>
    </main>

    <!-- ======== NEW GAME MODAL ======== -->
    <div id="newGameModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
        <div class="bg-gray-800 rounded-xl p-6 w-full max-w-md border border-gray-700 shadow-xl">
            <h2 class="text-lg font-bold text-white mb-4">New Game Settings</h2>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm text-gray-400 mb-1">Difficulty (Stockfish Depth)</label>
                    <input id="cfgDifficulty" type="range" min="1" max="15" value="5"
                           class="w-full accent-indigo-500" oninput="document.getElementById('cfgDiffLabel').textContent = this.value">
                    <div class="flex justify-between text-xs text-gray-500">
                        <span>Easy (1)</span>
                        <span id="cfgDiffLabel" class="text-white font-bold">5</span>
                        <span>Hard (15)</span>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm text-gray-400 mb-1">Timer (minutes)</label>
                        <select id="cfgTimer" class="w-full bg-gray-700 text-white border border-gray-600 rounded-lg px-3 py-2">
                            <option value="0">Off</option>
                            <option value="1">1 min</option>
                            <option value="3">3 min</option>
                            <option value="5">5 min</option>
                            <option value="10" selected>10 min</option>
                            <option value="15">15 min</option>
                            <option value="30">30 min</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-400 mb-1">Increment (seconds)</label>
                        <select id="cfgIncrement" class="w-full bg-gray-700 text-white border border-gray-600 rounded-lg px-3 py-2">
                            <option value="0" selected>Off</option>
                            <option value="1">+1s</option>
                            <option value="2">+2s</option>
                            <option value="3">+3s</option>
                            <option value="5">+5s</option>
                            <option value="10">+10s</option>
                            <option value="15">+15s</option>
                            <option value="30">+30s</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-sm text-gray-400 mb-1">Play As</label>
                    <div class="flex gap-2">
                        <button id="cfgWhiteBtn" onclick="selectColor('white')"
                                class="flex-1 py-2 rounded-lg font-semibold transition bg-white text-gray-900 border-2 border-indigo-500">
                            ⬜ White
                        </button>
                        <button id="cfgBlackBtn" onclick="selectColor('black')"
                                class="flex-1 py-2 rounded-lg font-semibold transition bg-gray-700 text-gray-300 border-2 border-transparent">
                            ⬛ Black
                        </button>
                    </div>
                </div>
            </div>
            <div class="flex gap-3 mt-6">
                <button onclick="closeNewGameModal()" class="flex-1 bg-gray-700 hover:bg-gray-600 text-white py-2 rounded-lg font-medium transition">Cancel</button>
                <button onclick="startNewGame()" class="flex-1 bg-green-600 hover:bg-green-700 text-white py-2 rounded-lg font-bold transition">Start Game</button>
            </div>
        </div>
    </div>

    <!-- ======== PROMOTION MODAL ======== -->
    <div id="promotionModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
        <div class="bg-gray-800 rounded-xl p-6 w-full max-w-sm border border-gray-700 shadow-xl text-center">
            <h2 class="text-lg font-bold text-white mb-4">Pawn Promotion</h2>
            <p class="text-gray-400 text-sm mb-4">Choose a piece:</p>
            <div class="flex justify-center gap-4">
                <button onclick="promoteWith('q')" class="text-5xl hover:scale-110 transition p-2" title="Queen">♛</button>
                <button onclick="promoteWith('r')" class="text-5xl hover:scale-110 transition p-2" title="Rook">♜</button>
                <button onclick="promoteWith('b')" class="text-5xl hover:scale-110 transition p-2" title="Bishop">♝</button>
                <button onclick="promoteWith('n')" class="text-5xl hover:scale-110 transition p-2" title="Knight">♞</button>
            </div>
        </div>
    </div>

    <!-- ======== GAME OVER MODAL ======== -->
    <div id="gameOverModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
        <div class="bg-gray-800 rounded-xl p-8 w-full max-w-sm border border-gray-700 shadow-xl text-center">
            <div id="gameOverIcon" class="text-6xl mb-3">♚</div>
            <h2 id="gameOverTitle" class="text-2xl font-bold text-white mb-1">Game Over</h2>
            <p id="gameOverMessage" class="text-gray-400 mb-6">—</p>
            <div class="flex gap-3">
                <button onclick="closeGameOverModal()" class="flex-1 bg-gray-700 hover:bg-gray-600 text-white py-2 rounded-lg font-medium transition">Close</button>
                <button onclick="closeGameOverModal(); openNewGameModal();" class="flex-1 bg-green-600 hover:bg-green-700 text-white py-2 rounded-lg font-bold transition">New Game</button>
            </div>
        </div>
    </div>

    <script src="assets/js/app.js"></script>
</body>
</html>
