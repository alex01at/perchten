// Zirbenholz-spalten-Minispiel - eigenständiges Modul, per ChopMinigame.open(onClose) von
// außen aufrufbar. Baut sein Modal selbst ins DOM, räumt sich beim Schließen wieder ab.
//
// WICHTIG: die Trefferzone wird NICHT hier im Client entschieden - der Server berechnet sie aus
// der seit Rundenstart verstrichenen SERVER-Zeit (siehe GameEngine::swingChop()). Die Animation
// hier ist nur die visuelle Nachbildung derselben Formel, damit es sich wie ein echtes
// Timing-Spiel anfühlt; ein manipulierter Client könnte höchstens die Anzeige verfälschen,
// nie die tatsächliche Belohnung.
const ChopMinigame = (() => {
    const PERIOD_SECONDS = 1.6;

    let overlay = null;
    let markerAnimId = null;
    let clientStartMs = null;
    let swingsLeft = 3;
    let onCloseCallback = null;

    function position(elapsedSeconds) {
        return 50 + 50 * Math.sin((2 * Math.PI * elapsedSeconds) / PERIOD_SECONDS);
    }

    function zoneAt(pct) {
        const dist = Math.abs(pct - 50);
        if (dist <= 5) return 'perfekt';
        if (dist <= 45) return 'gut';
        return 'verfehlt';
    }

    function build() {
        overlay = document.createElement('div');
        overlay.className = 'chop-overlay';
        overlay.innerHTML = `
            <div class="chop-modal">
                <h2>Zirbenholz spalten</h2>
                <div class="chop-hud">
                    <div class="chop-swings" id="chop-swings"></div>
                    <div class="chop-wood">🪵 <span id="chop-wood-total">0</span></div>
                </div>
                <div class="chop-scene">
                    <div class="chop-splinters" id="chop-splinters"></div>
                    <div class="chop-axe" id="chop-axe">🪓</div>
                    <div class="chop-log" id="chop-log">🪵</div>
                    <div class="chop-feedback" id="chop-feedback"></div>
                </div>
                <div class="chop-bar">
                    <div class="chop-zone chop-zone-red chop-zone-left"></div>
                    <div class="chop-zone chop-zone-yellow chop-zone-left"></div>
                    <div class="chop-zone chop-zone-green"></div>
                    <div class="chop-zone chop-zone-yellow chop-zone-right"></div>
                    <div class="chop-zone chop-zone-red chop-zone-right"></div>
                    <div class="chop-marker" id="chop-marker"></div>
                </div>
                <button class="btn primary chop-swing-btn" id="chop-swing-btn">ZUSCHLAGEN!</button>
                <div class="chop-summary hidden" id="chop-summary">
                    <p id="chop-summary-text"></p>
                    <button class="btn primary" id="chop-collect-btn">Einsammeln</button>
                </div>
            </div>
        `;
        document.body.appendChild(overlay);

        document.getElementById('chop-swing-btn').addEventListener('click', swing);
        document.getElementById('chop-log').addEventListener('click', swing);
        document.getElementById('chop-collect-btn').addEventListener('click', close);

        renderSwingsLeft();
    }

    function renderSwingsLeft() {
        const el = document.getElementById('chop-swings');
        if (!el) return;
        el.innerHTML = '';
        for (let i = 0; i < 3; i++) {
            const icon = document.createElement('span');
            icon.textContent = '🪓';
            icon.className = i < swingsLeft ? 'chop-swing-icon' : 'chop-swing-icon used';
            el.appendChild(icon);
        }
    }

    function animate() {
        const elapsed = (Date.now() - clientStartMs) / 1000;
        const pct = position(elapsed);
        const marker = document.getElementById('chop-marker');
        if (marker) marker.style.left = pct + '%';
        markerAnimId = requestAnimationFrame(animate);
    }

    function stopAnimation() {
        if (markerAnimId) cancelAnimationFrame(markerAnimId);
        markerAnimId = null;
    }

    function spawnSplinters(count) {
        const container = document.getElementById('chop-splinters');
        if (!container) return;
        for (let i = 0; i < count; i++) {
            const s = document.createElement('div');
            s.className = 'chop-splinter';
            const angle = (Math.random() - 0.5) * 140;
            const dist = 40 + Math.random() * 40;
            s.style.setProperty('--angle', angle + 'deg');
            s.style.setProperty('--dist', dist + 'px');
            container.appendChild(s);
            setTimeout(() => s.remove(), 700);
        }
    }

    function showFeedback(zone, reward) {
        const el = document.getElementById('chop-feedback');
        if (!el) return;
        const text = zone === 'perfekt' ? `PERFEKT! +${reward} Holz`
            : zone === 'gut' ? `GUT GESPALTEN! +${reward} Holz`
            : 'SPLITTER! +0';
        el.textContent = text;
        el.className = 'chop-feedback chop-feedback-' + zone;
        // Reflow erzwingen, damit die Animation bei wiederholtem gleichen Text neu startet.
        void el.offsetWidth;
        el.classList.add('chop-feedback-show');
        setTimeout(() => el.classList.remove('chop-feedback-show'), 900);

        if (zone === 'perfekt') {
            overlay.classList.add('chop-shake');
            setTimeout(() => overlay.classList.remove('chop-shake'), 350);
        }
        spawnSplinters(zone === 'verfehlt' ? 3 : zone === 'gut' ? 6 : 10);
    }

    async function swing() {
        const btn = document.getElementById('chop-swing-btn');
        if (btn.disabled) return;
        btn.disabled = true;

        // Eigene Zeitnahme GENAU beim Antippen (vor dem Netzwerk-Request) - auf dem Handy liegen
        // oft 100-300ms Laufzeit zwischen Tippen und Server-Antwort, und das "perfekt"-Fenster
        // ist nur ~50ms breit. Ohne das wäre die Trefferzone praktisch reiner Netzwerk-Zufall
        // statt Geschicklichkeit. Der Server bleibt trotzdem die Autorität: er vertraut diesem
        // Wert nur innerhalb einer Toleranz um seine eigene (am Server gemessene) verstrichene
        // Zeit (siehe GameEngine::swingChop()), ein manipulierter Client kann sich also nicht
        // einfach "immer perfekt" melden.
        const clientElapsedSeconds = (Date.now() - clientStartMs) / 1000;

        // Axt-Animation SOFORT auslösen, nicht erst nach der Server-Antwort - sonst fühlt sich
        // jeder Schlag wegen der Netzwerk-Laufzeit zusätzlich verzögert/"langsam" an, obwohl nur
        // die Wertung (Zone/Belohnung) tatsächlich auf die Antwort warten muss.
        const axe = document.getElementById('chop-axe');
        if (axe) {
            axe.classList.add('chop-axe-swing');
            setTimeout(() => axe.classList.remove('chop-axe-swing'), 300);
        }

        let result;
        try {
            result = await Api.post('/personal/chop/swing', { clientElapsedSeconds });
        } catch (e) {
            showFeedback('verfehlt', 0);
            btn.disabled = false;
            return;
        }

        showFeedback(result.zone, result.reward);
        swingsLeft = result.swingsLeft;
        renderSwingsLeft();

        const totalEl = document.getElementById('chop-wood-total');
        if (totalEl) totalEl.textContent = (parseInt(totalEl.textContent, 10) || 0) + result.reward;

        if (result.roundOver) {
            stopAnimation();
            setTimeout(showSummary, 900);
        } else {
            setTimeout(() => { btn.disabled = false; }, 800);
        }
    }

    function showSummary() {
        const total = document.getElementById('chop-wood-total').textContent;
        document.getElementById('chop-summary-text').textContent =
            `Runde beendet! Du hast ${total} Einheiten Zirbenholz geschnitzt!`;
        document.getElementById('chop-summary').classList.remove('hidden');
        document.getElementById('chop-swing-btn').classList.add('hidden');
    }

    function close() {
        stopAnimation();
        if (overlay) {
            overlay.remove();
            overlay = null;
        }
        if (onCloseCallback) onCloseCallback();
    }

    async function open(onClose) {
        onCloseCallback = onClose;
        swingsLeft = 3;
        build();

        let result;
        try {
            result = await Api.post('/personal/chop/start');
        } catch (e) {
            document.getElementById('chop-feedback').textContent = e.message || 'Noch nicht bereit';
            document.getElementById('chop-swing-btn').disabled = true;
            return;
        }

        clientStartMs = Date.now();
        animate();
    }

    return { open };
})();
