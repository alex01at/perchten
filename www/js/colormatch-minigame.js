// Farben-Merkspiel - eigenständiges Modul, per ColorMatchMinigame.open(onClose) von außen
// aufrufbar. Baut sein Modal selbst ins DOM, räumt sich beim Schließen wieder ab.
//
// Server generiert die komplette Zufallsfolge beim Start und gibt sie vollständig mit - kein
// Geheimnis vor dem Spieler (er muss sie ohnehin vorgespielt bekommen, um sie sich zu merken).
// Die tatsächliche WERTUNG (Tipp-Validierung + Belohnung) läuft trotzdem ausschließlich über den
// Server (GameEngine::submitColorMatchRound()) - der Client kann sich also nicht einfach einen
// Erfolg "ausdenken".
const ColorMatchMinigame = (() => {
    const COLOR_CLASSES = ['cm-color-0', 'cm-color-1', 'cm-color-2', 'cm-color-3', 'cm-color-4', 'cm-color-5'];
    const REVEAL_ON_MS = 500;
    const REVEAL_GAP_MS = 250;

    let overlay = null;
    let onCloseCallback = null;
    let sequence = [];
    let colorCount = 4;
    let currentRound = 0;
    let roundsTotal = 5;
    let localTaps = [];
    let inputLocked = true;

    function el(id) {
        return document.getElementById(id);
    }

    function build() {
        overlay = document.createElement('div');
        overlay.className = 'cm-overlay';
        overlay.innerHTML = `
            <div class="cm-modal">
                <h2>Farben-Merkspiel</h2>
                <div class="cm-hud">
                    <div class="cm-round">Runde <span id="cm-round-value">0</span>/${roundsTotal}</div>
                    <div class="cm-status" id="cm-status">Merken…</div>
                </div>
                <div class="cm-pots" id="cm-pots"></div>
                <div class="cm-summary hidden" id="cm-summary">
                    <p id="cm-summary-text"></p>
                    <button class="btn primary" id="cm-collect-btn">Einsammeln</button>
                </div>
            </div>
        `;
        document.body.appendChild(overlay);

        el('cm-collect-btn').addEventListener('click', close);
    }

    function buildPots() {
        const container = el('cm-pots');
        container.innerHTML = '';
        for (let i = 0; i < colorCount; i++) {
            const pot = document.createElement('button');
            pot.className = 'cm-pot ' + COLOR_CLASSES[i % COLOR_CLASSES.length];
            pot.dataset.colorIndex = String(i);
            pot.addEventListener('click', () => onPotTapped(i, pot));
            container.appendChild(pot);
        }
    }

    function potAt(index) {
        return el('cm-pots').querySelector(`[data-color-index="${index}"]`);
    }

    function flashPot(index, durationMs) {
        return new Promise(resolve => {
            const pot = potAt(index);
            if (!pot) { resolve(); return; }
            pot.classList.add('cm-pot-lit');
            setTimeout(() => {
                pot.classList.remove('cm-pot-lit');
                resolve();
            }, durationMs);
        });
    }

    async function playback(upToRound) {
        inputLocked = true;
        el('cm-status').textContent = 'Merken…';
        await new Promise(r => setTimeout(r, 300));
        for (let i = 0; i < upToRound; i++) {
            await flashPot(sequence[i], REVEAL_ON_MS);
            await new Promise(r => setTimeout(r, REVEAL_GAP_MS));
        }
        localTaps = [];
        inputLocked = false;
        el('cm-status').textContent = 'Jetzt du!';
    }

    async function onPotTapped(index, potEl) {
        if (inputLocked) return;

        potEl.classList.add('cm-pot-tapped');
        setTimeout(() => potEl.classList.remove('cm-pot-tapped'), 180);

        localTaps.push(index);

        if (localTaps.length < currentRound) {
            return;
        }

        // Komplette Runde eingetippt - sofort sperren und an den Server melden, der Rest
        // (nächste Runde vorspielen oder Zusammenfassung zeigen) hängt von der Antwort ab.
        inputLocked = true;
        el('cm-status').textContent = 'Prüfe…';

        let result;
        try {
            result = await Api.post('/personal/colormatch/submit', { taps: localTaps });
        } catch (e) {
            showSummary(e.message || 'Fehler', null);
            return;
        }

        if (!result.complete) {
            // result.round ist die soeben erfolgreich geschaffte Runde - die nächste Runde
            // braucht eine Farbe mehr.
            currentRound = result.round + 1;
            el('cm-round-value').textContent = String(currentRound);
            await playback(currentRound);
            return;
        }

        el('cm-round-value').textContent = String(result.roundsReached);
        if (result.correct) {
            overlay.classList.add('cm-shine');
            showSummary(`Alle ${result.roundsTotal} Runden gemerkt! Du hast ${result.reward} Einheiten Pigment gemischt!`, 'win');
        } else {
            showSummary(`Falsche Farbe - nach ${result.roundsReached} richtigen Runden trotzdem ${result.reward} Einheiten Pigment als Trostpreis.`, 'lose');
        }
    }

    function showSummary(text, outcome) {
        el('cm-status').textContent = '';
        el('cm-summary-text').textContent = text;
        el('cm-summary').classList.remove('hidden');
        if (outcome === 'lose') {
            overlay.classList.add('cm-shake');
            setTimeout(() => overlay.classList.remove('cm-shake'), 350);
        }
    }

    function close() {
        if (overlay) {
            overlay.remove();
            overlay = null;
        }
        if (onCloseCallback) onCloseCallback();
    }

    async function open(onClose) {
        onCloseCallback = onClose;
        currentRound = 0;
        localTaps = [];
        inputLocked = true;
        build();

        let result;
        try {
            result = await Api.post('/personal/colormatch/start');
        } catch (e) {
            el('cm-status').textContent = e.message || 'Noch nicht bereit';
            return;
        }

        sequence = result.sequence;
        colorCount = result.colorCount;
        roundsTotal = result.roundsTotal;
        el('cm-round-value').textContent = '0';

        buildPots();
        await playback(1);
        currentRound = 1;
        el('cm-round-value').textContent = '1';
    }

    return { open };
})();
