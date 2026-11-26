// "Fell striegeln"-Minispiel - eigenständiges Modul, per FellMinigame.open(onClose) von außen
// aufrufbar. Baut sein Modal selbst ins DOM, räumt sich beim Schließen wieder ab.
//
// Anders als beim Zirbenholz-Spalten (siehe chop-minigame.js) gibt es hier keine deterministische
// Formel, aus der der Server eine Wisch-Bewegung nachrechnen könnte - die Flecken-HP/Kollision
// laufen komplett lokal. Der Server erzwingt nur Rundenfenster (15s) + Cooldown + eine
// Höchstbelohnung aus der gemeldeten Fleckenzahl (siehe GameEngine::finishFellRound()),
// vertraut aber darauf, dass der Client die Anzahl ehrlich meldet - dokumentierte Einschränkung,
// siehe Projekt-Memory.
const FellMinigame = (() => {
    const ROUND_SECONDS = 15;
    const SPOTS_TOTAL = 7;
    const SPOT_MAX_HP = 100;
    // Wie viel HP ein Wisch-Tick abzieht, während die Bürste über einem Fleck steht - an die
    // ~60fps von requestAnimationFrame angelehnt, damit ein Fleck nicht in einem einzigen
    // Überstreichen sofort verschwindet, aber auch nicht zäh wirkt.
    const HP_PER_TICK = 6;

    let overlay = null;
    let timerId = null;
    let rafId = null;
    let endsAtMs = null;
    let onCloseCallback = null;
    let spots = [];
    let clearedCount = 0;
    let finished = false;
    let lastPointer = null;

    function el(id) {
        return document.getElementById(id);
    }

    function randomBetween(min, max) {
        return min + Math.random() * (max - min);
    }

    function build() {
        overlay = document.createElement('div');
        overlay.className = 'fell-overlay';
        overlay.innerHTML = `
            <div class="fell-modal">
                <h2>Fell striegeln</h2>
                <div class="fell-hud">
                    <div class="fell-timer">⏱ <span id="fell-timer-value">15</span>s</div>
                    <div class="fell-clean">Sauberkeit: <span id="fell-clean-count">0</span>/${SPOTS_TOTAL}</div>
                </div>
                <div class="fell-scene" id="fell-scene">
                    <img class="fell-pelt" src="img/minigame/fell.png" alt="">
                    <div class="fell-spots" id="fell-spots"></div>
                    <div class="fell-particles" id="fell-particles"></div>
                    <img class="fell-brush" id="fell-brush" src="img/minigame/buerste.png" alt="">
                </div>
                <div class="fell-summary hidden" id="fell-summary">
                    <p id="fell-summary-text"></p>
                    <button class="btn primary" id="fell-collect-btn">Einsammeln</button>
                </div>
            </div>
        `;
        document.body.appendChild(overlay);

        el('fell-collect-btn').addEventListener('click', close);

        const scene = el('fell-scene');
        scene.addEventListener('pointerdown', onPointerMove);
        scene.addEventListener('pointermove', onPointerMove);
        scene.addEventListener('pointerleave', () => { lastPointer = null; });
    }

    function spawnSpots() {
        const container = el('fell-spots');
        container.innerHTML = '';
        spots = [];

        for (let i = 0; i < SPOTS_TOTAL; i++) {
            const left = randomBetween(12, 82);
            const top = randomBetween(12, 82);
            const scale = randomBetween(0.6, 1.0);
            const rotation = randomBetween(0, 360);

            const node = document.createElement('img');
            node.className = 'fell-spot';
            node.src = 'img/minigame/fleck.png';
            node.style.left = left + '%';
            node.style.top = top + '%';
            node.style.setProperty('--rot', rotation + 'deg');
            node.style.setProperty('--scale', scale.toFixed(2));
            container.appendChild(node);

            spots.push({ node, hp: SPOT_MAX_HP, cleared: false });
        }

        clearedCount = 0;
        el('fell-clean-count').textContent = '0';
    }

    function spawnParticles(x, y, count) {
        const container = el('fell-particles');
        if (!container) return;
        for (let i = 0; i < count; i++) {
            const p = document.createElement('div');
            p.className = 'fell-particle';
            const angle = Math.random() * 360;
            const dist = 16 + Math.random() * 26;
            p.style.left = x + '%';
            p.style.top = y + '%';
            p.style.setProperty('--angle', angle + 'deg');
            p.style.setProperty('--dist', dist + 'px');
            container.appendChild(p);
            setTimeout(() => p.remove(), 600);
        }
    }

    function spawnClearPop(x, y) {
        const container = el('fell-particles');
        if (!container) return;
        const pop = document.createElement('div');
        pop.className = 'fell-clear-pop';
        pop.textContent = '+1 Faser';
        pop.style.left = x + '%';
        pop.style.top = y + '%';
        container.appendChild(pop);
        setTimeout(() => pop.remove(), 800);
    }

    function onPointerMove(evt) {
        if (finished) return;
        const scene = el('fell-scene');
        const brush = el('fell-brush');
        if (!scene || !brush) return;

        const rect = scene.getBoundingClientRect();
        const xPct = ((evt.clientX - rect.left) / rect.width) * 100;
        const yPct = ((evt.clientY - rect.top) / rect.height) * 100;
        brush.style.left = xPct + '%';
        brush.style.top = yPct + '%';
        brush.classList.add('fell-brush-active');

        lastPointer = { x: evt.clientX, y: evt.clientY };
        checkCollisions(evt.clientX, evt.clientY);
    }

    function checkCollisions(clientX, clientY) {
        const sceneRect = el('fell-scene').getBoundingClientRect();

        spots.forEach(spot => {
            if (spot.cleared) return;
            const r = spot.node.getBoundingClientRect();
            const hit = clientX >= r.left && clientX <= r.right && clientY >= r.top && clientY <= r.bottom;
            if (!hit) return;

            spot.hp -= HP_PER_TICK;
            const xPct = ((r.left + r.width / 2 - sceneRect.left) / sceneRect.width) * 100;
            const yPct = ((r.top + r.height / 2 - sceneRect.top) / sceneRect.height) * 100;

            if (spot.hp <= 0) {
                spot.cleared = true;
                spot.node.classList.add('fell-spot-cleared');
                setTimeout(() => spot.node.remove(), 260);
                clearedCount++;
                el('fell-clean-count').textContent = String(clearedCount);
                spawnClearPop(xPct, yPct);
                if (clearedCount >= SPOTS_TOTAL) {
                    finishRound();
                }
            } else {
                const ratio = Math.max(spot.hp / SPOT_MAX_HP, 0);
                spot.node.style.opacity = String(0.35 + 0.65 * ratio);
                spot.node.style.setProperty('--scale', (0.4 + 0.6 * ratio).toFixed(2));
                spawnParticles(xPct, yPct, 2);
            }
        });
    }

    function tickTimer() {
        const remainingMs = Math.max(endsAtMs - Date.now(), 0);
        const remainingSeconds = Math.ceil(remainingMs / 1000);
        const timerEl = el('fell-timer-value');
        if (timerEl) timerEl.textContent = String(remainingSeconds);

        if (remainingMs <= 0) {
            finishRound();
            return;
        }
        rafId = requestAnimationFrame(tickTimer);
    }

    async function finishRound() {
        if (finished) return;
        finished = true;
        if (rafId) cancelAnimationFrame(rafId);

        const brush = el('fell-brush');
        if (brush) brush.classList.remove('fell-brush-active');

        if (clearedCount >= SPOTS_TOTAL) {
            el('fell-scene').classList.add('fell-shine');
        }

        let result;
        try {
            result = await Api.post('/personal/fell/finish', { spotsCleared: clearedCount });
        } catch (e) {
            showSummary(`Runde beendet, aber die Belohnung konnte nicht gutgeschrieben werden (${e.message || 'Fehler'}).`);
            return;
        }

        const bonusText = result.bonusApplied ? ' inkl. Bonus für ein makelloses Fell!' : '';
        showSummary(`Runde beendet! Du hast ${result.reward} Einheiten Fell gestriegelt${bonusText}`);
    }

    function showSummary(text) {
        el('fell-summary-text').textContent = text;
        el('fell-summary').classList.remove('hidden');
    }

    function close() {
        if (rafId) cancelAnimationFrame(rafId);
        if (timerId) clearTimeout(timerId);
        if (overlay) {
            overlay.remove();
            overlay = null;
        }
        if (onCloseCallback) onCloseCallback();
    }

    async function open(onClose) {
        onCloseCallback = onClose;
        finished = false;
        clearedCount = 0;
        build();
        spawnSpots();

        try {
            await Api.post('/personal/fell/start');
        } catch (e) {
            showSummary(e.message || 'Noch nicht bereit');
            return;
        }

        endsAtMs = Date.now() + ROUND_SECONDS * 1000;
        rafId = requestAnimationFrame(tickTimer);
    }

    return { open };
})();
