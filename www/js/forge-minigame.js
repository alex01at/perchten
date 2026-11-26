// "In der Schmiede"-Minispiel - eigenständiges Modul, per ForgeMinigame.open(onClose) von außen
// aufrufbar. Baut sein Modal selbst ins DOM, räumt sich beim Schließen wieder ab.
//
// Anders als beim Fell-striegeln (siehe fell-minigame.js) ist die Hitze-Mechanik hier wieder voll
// server-authoritativ wie beim Zirbenholz-Spalten: Hitze fällt mit fester Rate, der Blasebalg
// erhöht sie um einen festen Betrag - der Server rechnet die aktuelle Hitze bei JEDEM Blasebalg-
// /Hammer-Aufruf aus dem gespeicherten Wert + verstrichener Server-Zeit neu aus
// (GameEngine::forgeHeatNow()). Der Client animiert zwischen den Server-Antworten nur dieselbe
// Zerfallsformel lokal nach, kann die tatsächliche Wertung aber nicht beeinflussen.
const ForgeMinigame = (() => {
    let overlay = null;
    let rafId = null;
    let endsAtMs = null;
    let onCloseCallback = null;
    let finished = false;

    let decayPerSecond = 5;
    let bellowsBoost = 10;
    let optimalMin = 60;
    let optimalMax = 90;
    let coldThreshold = 40;
    let overheatThreshold = 95;
    let targetMetall = 30;

    let heatAtSync = 0;
    let syncTimeMs = 0;
    let totalReward = 0;

    function el(id) {
        return document.getElementById(id);
    }

    function clientHeat() {
        const elapsedSeconds = (Date.now() - syncTimeMs) / 1000;
        return Math.max(0, Math.min(100, heatAtSync - elapsedSeconds * decayPerSecond));
    }

    function build() {
        overlay = document.createElement('div');
        overlay.className = 'forge-overlay';
        overlay.innerHTML = `
            <div class="forge-modal">
                <h2>In der Schmiede</h2>
                <div class="forge-hud">
                    <div class="forge-timer">⏱ <span id="forge-timer-value">20</span>s</div>
                    <div class="forge-progress">Metall: <span id="forge-progress-value">0</span>/${targetMetall}</div>
                </div>
                <div class="forge-heat-gauge">
                    <div class="forge-heat-zones">
                        <div class="forge-heat-zone forge-heat-cold"></div>
                        <div class="forge-heat-zone forge-heat-mid-low"></div>
                        <div class="forge-heat-zone forge-heat-optimal"></div>
                        <div class="forge-heat-zone forge-heat-mid-high"></div>
                        <div class="forge-heat-zone forge-heat-overheat"></div>
                    </div>
                    <div class="forge-heat-marker" id="forge-heat-marker"></div>
                </div>
                <div class="forge-scene" id="forge-scene">
                    <img class="forge-anvil" id="forge-anvil" src="img/minigame/amboss.png" alt="">
                    <img class="forge-hammer" id="forge-hammer" src="img/minigame/hammer.png" alt="">
                    <img class="forge-bellows" id="forge-bellows" src="img/minigame/blasebalg.png" alt="">
                    <div class="forge-particles" id="forge-particles"></div>
                    <div class="forge-feedback" id="forge-feedback"></div>
                </div>
                <div class="forge-summary hidden" id="forge-summary">
                    <p id="forge-summary-text"></p>
                    <button class="btn primary" id="forge-collect-btn">Einsammeln</button>
                </div>
            </div>
        `;
        document.body.appendChild(overlay);

        el('forge-collect-btn').addEventListener('click', close);
        el('forge-anvil').addEventListener('click', hammer);
        el('forge-bellows').addEventListener('click', bellows);
    }

    function spawnSparks(count) {
        const container = el('forge-particles');
        if (!container) return;
        for (let i = 0; i < count; i++) {
            const s = document.createElement('div');
            s.className = 'forge-spark';
            const angle = (Math.random() - 0.5) * 160 - 90;
            const dist = 30 + Math.random() * 50;
            s.style.setProperty('--angle', angle + 'deg');
            s.style.setProperty('--dist', dist + 'px');
            container.appendChild(s);
            setTimeout(() => s.remove(), 650);
        }
    }

    function showFeedback(zone, reward) {
        const feedbackEl = el('forge-feedback');
        if (!feedbackEl) return;
        const text = zone === 'gut' ? `SCHLAG! +${reward} Metall`
            : zone === 'mittel' ? `Grenzwertig +${reward}`
            : zone === 'zu_kalt' ? 'Zu kalt!'
            : 'Zu heiß!';
        feedbackEl.textContent = text;
        feedbackEl.className = 'forge-feedback forge-feedback-' + zone;
        void feedbackEl.offsetWidth;
        feedbackEl.classList.add('forge-feedback-show');
        setTimeout(() => feedbackEl.classList.remove('forge-feedback-show'), 800);

        if (zone === 'gut') {
            overlay.classList.add('forge-shake');
            setTimeout(() => overlay.classList.remove('forge-shake'), 300);
        }
        spawnSparks(zone === 'gut' ? 12 : zone === 'mittel' ? 5 : 2);

        const hammerEl = el('forge-hammer');
        if (hammerEl) {
            hammerEl.classList.add('forge-hammer-swing');
            setTimeout(() => hammerEl.classList.remove('forge-hammer-swing'), 280);
        }
    }

    function updateHeatDisplay() {
        const heat = clientHeat();
        const marker = el('forge-heat-marker');
        if (marker) marker.style.left = heat + '%';

        const anvil = el('forge-anvil');
        if (anvil) {
            // Kälter -> dunkler/rötlicher, heißer -> heller/gelblicher - rein optisches Feedback,
            // die tatsächliche Wertung kommt ausschließlich vom Server.
            const brightness = 0.75 + (heat / 100) * 0.55;
            const saturate = 0.7 + (heat / 100) * 0.6;
            anvil.style.filter = `brightness(${brightness.toFixed(2)}) saturate(${saturate.toFixed(2)})`;
        }
        return heat;
    }

    function tick() {
        updateHeatDisplay();

        const remainingMs = Math.max(endsAtMs - Date.now(), 0);
        const timerEl = el('forge-timer-value');
        if (timerEl) timerEl.textContent = String(Math.ceil(remainingMs / 1000));

        if (remainingMs <= 0) {
            finishRound('Die Zeit ist abgelaufen.');
            return;
        }
        rafId = requestAnimationFrame(tick);
    }

    async function bellows() {
        if (finished) return;
        const bellowsEl = el('forge-bellows');
        if (bellowsEl) {
            bellowsEl.classList.add('forge-bellows-pressed');
            setTimeout(() => bellowsEl.classList.remove('forge-bellows-pressed'), 220);
        }

        let result;
        try {
            result = await Api.post('/personal/forge/bellows');
        } catch (e) {
            if (e instanceof ApiError && e.status === 409) finishRound('Die Runde ist bereits vorbei.');
            return;
        }
        heatAtSync = result.heat;
        syncTimeMs = Date.now();
        updateHeatDisplay();
    }

    async function hammer() {
        if (finished) return;

        let result;
        try {
            result = await Api.post('/personal/forge/hammer');
        } catch (e) {
            if (e instanceof ApiError && e.status === 409) finishRound('Die Runde ist bereits vorbei.');
            return;
        }

        heatAtSync = result.heat;
        syncTimeMs = Date.now();
        totalReward += result.reward;

        showFeedback(result.zone, result.reward);
        const progressEl = el('forge-progress-value');
        if (progressEl) progressEl.textContent = String(result.progressMetall);

        if (result.roundOver) {
            const reachedTarget = result.progressMetall >= targetMetall;
            finishRound(reachedTarget ? 'Der Fortschrittsbalken ist voll!' : 'Die Zeit ist abgelaufen.');
        }
    }

    function finishRound(reasonText) {
        if (finished) return;
        finished = true;
        if (rafId) cancelAnimationFrame(rafId);

        el('forge-summary-text').textContent = `${reasonText} Du hast insgesamt ${totalReward} Einheiten Metall geschmiedet!`;
        el('forge-summary').classList.remove('hidden');
    }

    function close() {
        if (rafId) cancelAnimationFrame(rafId);
        if (overlay) {
            overlay.remove();
            overlay = null;
        }
        if (onCloseCallback) onCloseCallback();
    }

    async function open(onClose) {
        onCloseCallback = onClose;
        finished = false;
        totalReward = 0;
        build();

        let result;
        try {
            result = await Api.post('/personal/forge/start');
        } catch (e) {
            el('forge-summary-text').textContent = e.message || 'Noch nicht bereit';
            el('forge-summary').classList.remove('hidden');
            return;
        }

        decayPerSecond = result.decayPerSecond;
        bellowsBoost = result.bellowsBoost;
        optimalMin = result.optimalMin;
        optimalMax = result.optimalMax;
        coldThreshold = result.coldThreshold;
        overheatThreshold = result.overheatThreshold;
        targetMetall = result.targetMetall;

        const zoneWidths = [
            ['forge-heat-cold', coldThreshold],
            ['forge-heat-mid-low', optimalMin - coldThreshold],
            ['forge-heat-optimal', optimalMax - optimalMin],
            ['forge-heat-mid-high', overheatThreshold - optimalMax],
            ['forge-heat-overheat', 100 - overheatThreshold],
        ];
        zoneWidths.forEach(([cls, width]) => {
            const zoneEl = overlay.querySelector('.' + cls);
            if (zoneEl) zoneEl.style.width = width + '%';
        });

        heatAtSync = 0;
        syncTimeMs = Date.now();
        endsAtMs = Date.now() + result.durationSeconds * 1000;
        rafId = requestAnimationFrame(tick);
    }

    return { open };
})();
