// Admin-Panel - komplett eigenständig von app.js/api.js (eigener Token, eigene Session,
// keine Vermischung mit dem Spieler-Login). Token liegt in sessionStorage statt localStorage -
// bewusst: ein Admin-Tab soll sich nicht "von selbst" über Tage offen halten.
(() => {
    const TOKEN_KEY = 'perchten_admin_token';
    const el = id => document.getElementById(id);

    function apiBase() {
        return (window.PERCHTEN_CONFIG && window.PERCHTEN_CONFIG.API_BASE_URL) || '/api';
    }

    function getToken() {
        return sessionStorage.getItem(TOKEN_KEY);
    }

    function setToken(token) {
        sessionStorage.setItem(TOKEN_KEY, token);
    }

    function clearToken() {
        sessionStorage.removeItem(TOKEN_KEY);
    }

    async function adminFetch(path, options = {}) {
        const headers = { 'Content-Type': 'application/json' };
        const token = getToken();
        if (token) headers['Authorization'] = 'Bearer ' + token;

        let res;
        try {
            res = await fetch(apiBase() + path, {
                method: options.method || 'GET',
                headers,
                body: options.body ? JSON.stringify(options.body) : undefined,
            });
        } catch (e) {
            throw new Error('Netzwerkfehler - ist der API-Server erreichbar?');
        }

        const data = await res.json().catch(() => null);

        if (res.status === 401) {
            clearToken();
            showLogin();
            throw new Error('Sitzung abgelaufen - bitte neu anmelden');
        }
        if (!res.ok) {
            throw new Error((data && data.error) || 'Fehler');
        }
        return data;
    }

    function showToast(message) {
        const toast = el('admin-toast');
        toast.textContent = message;
        toast.classList.add('visible');
        setTimeout(() => toast.classList.remove('visible'), 2200);
    }

    function showLogin() {
        el('admin-login-screen').classList.remove('hidden');
        el('admin-main-screen').classList.add('hidden');
    }

    function showMain() {
        el('admin-login-screen').classList.add('hidden');
        el('admin-main-screen').classList.remove('hidden');
        switchTab('players');
    }

    function switchTab(tab) {
        document.querySelectorAll('.admin-tab-panel').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.admin-nav .nav-btn').forEach(b => b.classList.remove('active'));
        el('admin-tab-' + tab).classList.add('active');
        document.querySelector(`.admin-nav [data-admin-tab="${tab}"]`).classList.add('active');

        if (tab === 'players') loadPlayers();
        if (tab === 'clubs') loadClubs();
        if (tab === 'catalog') loadCatalog();
        if (tab === 'config') loadConfig();
        if (tab === 'announcements') loadAnnouncements();
        if (tab === 'events') loadEvents();
        if (tab === 'solo-lauf') loadSoloLaeufe();
        if (tab === 'seasons') loadSeasons();
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    // --- Spieler -------------------------------------------------------------

    async function loadPlayers() {
        const panel = el('admin-tab-players');
        panel.innerHTML = '<p class="hint">Lädt…</p>';
        let data;
        try {
            data = await adminFetch('/admin/players');
        } catch (e) {
            panel.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
            return;
        }

        let html = '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>' +
            '<th>ID</th><th>Name</th><th>Geschlecht</th><th>Verein</th>' +
            '<th>Holz</th><th>Fell</th><th>Metall</th><th>Pigment</th><th></th><th></th>' +
            '</tr></thead><tbody>';

        data.players.forEach(p => {
            html += `
                <tr data-player-id="${p.id}">
                    <td data-label="ID">${p.id}</td>
                    <td class="admin-name-cell" data-label="Name">${escapeHtml(p.username)}</td>
                    <td data-label="Geschlecht">${escapeHtml(p.gender)}</td>
                    <td data-label="Verein">${escapeHtml(p.club || '–')}</td>
                    <td data-label="Holz"><input type="number" min="0" data-field="holz" value="${p.holz}"></td>
                    <td data-label="Fell"><input type="number" min="0" data-field="fell" value="${p.fell}"></td>
                    <td data-label="Metall"><input type="number" min="0" data-field="metall" value="${p.metall}"></td>
                    <td data-label="Pigment"><input type="number" min="0" data-field="pigment" value="${p.pigment}"></td>
                    <td data-label=""><button class="btn primary admin-save-btn" data-save-player="${p.id}">Speichern</button></td>
                    <td data-label=""><button class="btn danger admin-danger-btn" data-delete-player="${p.id}">Löschen</button></td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';
        panel.innerHTML = html;
    }

    async function savePlayer(playerId, row) {
        const fields = {};
        row.querySelectorAll('[data-field]').forEach(input => {
            fields[input.dataset.field] = parseInt(input.value, 10) || 0;
        });
        try {
            await adminFetch('/admin/players/update', { method: 'POST', body: { playerId, ...fields } });
            showToast('Gespeichert');
        } catch (e) {
            showToast(e.message);
        }
    }

    async function deletePlayer(playerId) {
        if (!confirm('Diesen Spieler wirklich unwiderruflich löschen (inkl. Verein, falls Obmann)?')) return;
        try {
            await adminFetch('/admin/players/delete', { method: 'POST', body: { playerId } });
            showToast('Gelöscht');
            loadPlayers();
        } catch (e) {
            showToast(e.message);
        }
    }

    // --- Vereine ---------------------------------------------------------------

    async function loadClubs() {
        const panel = el('admin-tab-clubs');
        panel.innerHTML = '<p class="hint">Lädt…</p>';
        let data;
        try {
            data = await adminFetch('/admin/clubs');
        } catch (e) {
            panel.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
            return;
        }

        let html = '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>' +
            '<th>ID</th><th>Name</th><th>Obmann</th><th>Level</th><th>Mitglieder</th>' +
            '<th>Holz</th><th>Fell</th><th>Metall</th><th>Pigment</th><th>Kasse</th><th>Ansehen</th><th></th>' +
            '</tr></thead><tbody>';

        data.clubs.forEach(c => {
            html += `
                <tr data-club-id="${c.id}">
                    <td data-label="ID">${c.id}</td>
                    <td class="admin-name-cell" data-label="Name">${escapeHtml(c.name)}</td>
                    <td data-label="Obmann">${escapeHtml(c.obmannUsername)}</td>
                    <td data-label="Level">${c.level}</td>
                    <td data-label="Mitglieder">${c.memberCount}</td>
                    <td data-label="Holz"><input type="number" min="0" data-field="holz" value="${c.holz}"></td>
                    <td data-label="Fell"><input type="number" min="0" data-field="fell" value="${c.fell}"></td>
                    <td data-label="Metall"><input type="number" min="0" data-field="metall" value="${c.metall}"></td>
                    <td data-label="Pigment"><input type="number" min="0" data-field="pigment" value="${c.pigment}"></td>
                    <td data-label="Kasse"><input type="number" min="0" data-field="credits" value="${c.credits}"></td>
                    <td data-label="Ansehen"><input type="number" min="0" data-field="reputation" value="${c.reputation}"></td>
                    <td data-label="">
                        <button class="btn primary admin-save-btn" data-save-club="${c.id}">Speichern</button>
                        <button class="btn" data-show-chat="${c.id}" data-chat-name="${escapeHtml(c.name)}">Chat</button>
                    </td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';
        panel.innerHTML = html;
    }

    async function showClubChat(clubId, clubName) {
        const overlay = document.createElement('div');
        overlay.className = 'admin-modal-overlay';
        overlay.innerHTML = `
            <div class="admin-modal">
                <h2>Vereinschat: ${escapeHtml(clubName)}</h2>
                <div class="admin-chat-messages"><p class="hint">Lädt…</p></div>
                <button class="btn" data-close-chat>Schließen</button>
            </div>
        `;
        document.body.appendChild(overlay);

        const close = () => overlay.remove();
        overlay.addEventListener('click', evt => {
            if (evt.target === overlay || evt.target.closest('[data-close-chat]')) close();
        });

        const box = overlay.querySelector('.admin-chat-messages');
        try {
            const data = await adminFetch(`/admin/clubs/chat?clubId=${clubId}`);
            if (data.messages.length === 0) {
                box.innerHTML = '<p class="hint">Noch keine Nachrichten.</p>';
                return;
            }
            box.innerHTML = data.messages.map(m => `
                <div class="admin-chat-row">
                    <span class="admin-chat-meta">${escapeHtml(m.username)} · ${escapeHtml(m.createdAt)}</span>
                    <span class="admin-chat-body">${escapeHtml(m.body)}</span>
                </div>
            `).join('');
            box.scrollTop = box.scrollHeight;
        } catch (e) {
            box.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
        }
    }

    async function saveClub(clubId, row) {
        const fields = {};
        row.querySelectorAll('[data-field]').forEach(input => {
            fields[input.dataset.field] = parseInt(input.value, 10) || 0;
        });
        try {
            await adminFetch('/admin/clubs/update', { method: 'POST', body: { clubId, ...fields } });
            showToast('Gespeichert');
        } catch (e) {
            showToast(e.message);
        }
    }

    // --- Ausrüstungskatalog ------------------------------------------------------

    async function loadCatalog() {
        const panel = el('admin-tab-catalog');
        panel.innerHTML = '<p class="hint">Lädt…</p>';
        let data;
        try {
            data = await adminFetch('/admin/equipment-catalog');
        } catch (e) {
            panel.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
            return;
        }

        let html = '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>' +
            '<th>Name</th><th>Art</th><th>Qualität</th><th>Holz</th><th>Fell</th><th>Metall</th>' +
            '<th>Pigment</th><th>Craft-Sek.</th><th>Leistungswert</th><th>Kasse (Sofortkauf)</th><th></th>' +
            '</tr></thead><tbody>';

        data.equipmentCatalog.forEach(e => {
            html += `
                <tr data-level-id="${e.levelId}">
                    <td class="admin-name-cell" data-label="Name">${escapeHtml(e.name)}</td>
                    <td data-label="Art">${escapeHtml(e.kind)}</td>
                    <td data-label="Qualität">${e.qualityLevel}</td>
                    <td data-label="Holz"><input type="number" min="0" data-field="costHolz" value="${e.costHolz}"></td>
                    <td data-label="Fell"><input type="number" min="0" data-field="costFell" value="${e.costFell}"></td>
                    <td data-label="Metall"><input type="number" min="0" data-field="costMetall" value="${e.costMetall}"></td>
                    <td data-label="Pigment"><input type="number" min="0" data-field="costPigment" value="${e.costPigment}"></td>
                    <td data-label="Craft-Sek."><input type="number" min="0" data-field="craftSeconds" value="${e.craftSeconds}"></td>
                    <td data-label="Leistungswert"><input type="number" min="0" data-field="performanceValue" value="${e.performanceValue}"></td>
                    <td data-label="Kasse (Sofortkauf)"><input type="number" min="0" data-field="costCredits" value="${e.costCredits}"></td>
                    <td data-label=""><button class="btn primary admin-save-btn" data-save-level="${e.levelId}">Speichern</button></td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';
        panel.innerHTML = html;
    }

    async function saveLevel(levelId, row) {
        const fields = {};
        row.querySelectorAll('[data-field]').forEach(input => {
            fields[input.dataset.field] = parseInt(input.value, 10) || 0;
        });
        try {
            await adminFetch('/admin/equipment-catalog/update', { method: 'POST', body: { levelId, ...fields } });
            showToast('Gespeichert');
        } catch (e) {
            showToast(e.message);
        }
    }

    // --- Spielbalance (game_config) ----------------------------------------------

    async function loadConfig() {
        const panel = el('admin-tab-config');
        panel.innerHTML = '<p class="hint">Lädt…</p>';
        let data;
        try {
            data = await adminFetch('/admin/config');
        } catch (e) {
            panel.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
            return;
        }

        const categoryLabels = {
            produktion: 'Vereins-Grundproduktion',
            verein: 'Verein',
            training: 'Training',
            sammeln: 'Einfacher Klick-Sammler',
            minispiel_holz: 'Minispiel: Holz spalten',
            minispiel_fell: 'Minispiel: Fell striegeln',
            minispiel_schmiede: 'Minispiel: In der Schmiede',
            minispiel_pigment: 'Minispiel: Farben-Merkspiel',
            solo_lauf: 'Solo-Lauf',
            event_generator: 'Veranstaltungs-Generator',
        };

        const byCategory = {};
        data.config.forEach(c => {
            byCategory[c.category] = byCategory[c.category] || [];
            byCategory[c.category].push(c);
        });

        let html = '';
        Object.entries(byCategory).forEach(([category, rows]) => {
            html += `<h3 class="admin-category-heading">${escapeHtml(categoryLabels[category] || category)}</h3>`;
            html += '<div class="admin-table-wrap"><table class="admin-table admin-config-table"><thead><tr>' +
                '<th>Name</th><th>Wert</th><th>Beschreibung</th><th></th></tr></thead><tbody>';
            rows.forEach(c => {
                html += `
                    <tr data-config-key="${escapeHtml(c.key)}">
                        <td class="admin-name-cell" data-label="Name">${escapeHtml(c.label)}<br><span class="admin-config-key">${escapeHtml(c.key)}</span></td>
                        <td data-label="Wert"><input type="number" step="any" data-field="value" value="${c.value}"></td>
                        <td class="admin-config-desc" data-label="Beschreibung">${escapeHtml(c.description)}</td>
                        <td data-label=""><button class="btn primary admin-save-btn" data-save-config="${escapeHtml(c.key)}">Speichern</button></td>
                    </tr>
                `;
            });
            html += '</tbody></table></div>';
        });
        panel.innerHTML = html;
    }

    async function saveConfig(key, row) {
        const value = parseFloat(row.querySelector('[data-field="value"]').value);
        try {
            await adminFetch('/admin/config/update', { method: 'POST', body: { key, value } });
            showToast('Gespeichert');
        } catch (e) {
            showToast(e.message);
        }
    }

    // --- Nachrichten (Ankündigungen, werden allen Spielern im Spiel angezeigt) -----------------

    async function loadAnnouncements() {
        const panel = el('admin-tab-announcements');
        panel.innerHTML = '<p class="hint">Lädt…</p>';
        let data;
        try {
            data = await adminFetch('/admin/announcements');
        } catch (e) {
            panel.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
            return;
        }

        let html = `
            <div class="admin-announcement-form">
                <input id="admin-announcement-title" type="text" maxlength="120" placeholder="Titel">
                <textarea id="admin-announcement-body" maxlength="2000" placeholder="Text"></textarea>
                <button class="btn primary" id="admin-announcement-create-btn">Veröffentlichen</button>
            </div>
        `;

        html += '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>' +
            '<th>Erstellt</th><th>Titel</th><th>Text</th><th></th></tr></thead><tbody>';
        data.announcements.forEach(a => {
            html += `
                <tr data-announcement-id="${a.id}">
                    <td data-label="Erstellt">${escapeHtml(a.createdAt)}</td>
                    <td class="admin-name-cell" data-label="Titel">${escapeHtml(a.title)}</td>
                    <td class="admin-config-desc" data-label="Text">${escapeHtml(a.body)}</td>
                    <td data-label=""><button class="btn danger admin-danger-btn" data-delete-announcement="${a.id}">Löschen</button></td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';
        panel.innerHTML = html;
    }

    async function createAnnouncement() {
        const title = el('admin-announcement-title').value.trim();
        const body = el('admin-announcement-body').value.trim();
        if (!title || !body) {
            showToast('Titel und Text ausfüllen');
            return;
        }
        try {
            await adminFetch('/admin/announcements/create', { method: 'POST', body: { title, body } });
            showToast('Veröffentlicht');
            loadAnnouncements();
        } catch (e) {
            showToast(e.message);
        }
    }

    async function deleteAnnouncement(id) {
        if (!confirm('Diese Ankündigung wirklich löschen?')) return;
        try {
            await adminFetch('/admin/announcements/delete', { method: 'POST', body: { id } });
            showToast('Gelöscht');
            loadAnnouncements();
        } catch (e) {
            showToast(e.message);
        }
    }

    // --- Veranstaltungen (Buchungs-Slots mit Rahmenbedingungen, die Vereine erfüllen müssen) -----

    function qualityLabel(level) {
        return { 0: 'keine Anforderung', 1: 'einfach', 2: 'geschnitzt', 3: 'meisterhaft' }[level] || ('Q' + level);
    }

    // datetime-local liefert "YYYY-MM-DDTHH:MM" in der LOKALEN Zeitzone des Browsers - für den
    // Server (der alle Datums-/Uhrzeitspalten als UTC führt, siehe GameEngine::toEpoch()) muss das
    // erst in echtes UTC umgerechnet werden, sonst verschieben sich Termine um die Zeitzonen-
    // differenz zwischen Admin-Browser und Server.
    function localDatetimeToUtcIso(value) {
        return value ? new Date(value).toISOString() : '';
    }

    // Für die Tabelle genügt eine einfache lokale Anzeige der (als UTC gespeicherten) Server-Zeit -
    // Admin.php liefert z.B. "2026-12-06 18:30:00" roh durch, hier nur UTC-Suffix ergänzen, damit
    // der Browser es nicht fälschlich als lokale Zeit interpretiert.
    function formatServerDatetime(mysqlDatetime) {
        return new Date(mysqlDatetime.replace(' ', 'T') + 'Z').toLocaleString('de-AT');
    }

    async function loadEvents() {
        const panel = el('admin-tab-events');
        panel.innerHTML = '<p class="hint">Lädt…</p>';
        let data, seasonsData;
        try {
            [data, seasonsData] = await Promise.all([adminFetch('/admin/events'), adminFetch('/admin/seasons')]);
        } catch (e) {
            panel.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
            return;
        }

        const seasonsById = {};
        seasonsData.seasons.forEach(s => { seasonsById[s.id] = s; });
        const seasonOptions = seasonsData.seasons.map(s =>
            `<option value="${s.id}">${escapeHtml(s.name)}${s.resolved ? ' (abgeschlossen)' : ''}</option>`
        ).join('');

        let html = `
            <div class="admin-announcement-form admin-event-form">
                <input id="admin-event-name" type="text" maxlength="80" placeholder="Name (z.B. Adventmarkt Hundsheim)">
                <label>Stufe
                    <select id="admin-event-tier">
                        <option value="1">1</option><option value="2">2</option><option value="3">3</option>
                    </select>
                </label>
                <label>Auftrittstermin <input id="admin-event-slot-at" type="datetime-local"></label>
                <label>Bewerbungsfrist <input id="admin-event-deadline" type="datetime-local"></label>
                <label>Min. verfügbare Mitglieder <input id="admin-event-min-members" type="number" min="0" value="0"></label>
                <label>Min. Ausrüstungsqualität
                    <select id="admin-event-min-quality">
                        <option value="0">keine Anforderung</option>
                        <option value="1">einfach</option>
                        <option value="2">geschnitzt</option>
                        <option value="3">meisterhaft</option>
                    </select>
                </label>
                <label>Anzahl Plätze (Gewinner) <input id="admin-event-max-winners" type="number" min="1" value="1"></label>
                <label>Belohnung Kasse <input id="admin-event-reward-credits" type="number" min="0" value="0"></label>
                <label>Belohnung Ansehen <input id="admin-event-reward-reputation" type="number" min="0" value="0"></label>
                <label>Belohnung Holz <input id="admin-event-reward-holz" type="number" min="0" value="0"></label>
                <label>Belohnung Fell <input id="admin-event-reward-fell" type="number" min="0" value="0"></label>
                <label>Belohnung Metall <input id="admin-event-reward-metall" type="number" min="0" value="0"></label>
                <label>Belohnung Pigment <input id="admin-event-reward-pigment" type="number" min="0" value="0"></label>
                <label>Saison
                    <select id="admin-event-season"><option value="">keine</option>${seasonOptions}</select>
                </label>
                <label class="admin-checkbox-label"><input id="admin-event-is-finale" type="checkbox"> Ist Finale-Event</label>
                <button class="btn primary" id="admin-event-create-btn">Veröffentlichen</button>
            </div>
        `;

        html += '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>' +
            '<th>Name</th><th>Stufe</th><th>Termin</th><th>Bewerbungsfrist</th><th>Bedingungen</th>' +
            '<th>Belohnung</th><th>Plätze</th><th>Bewerbungen</th><th>Saison</th><th>Status</th><th></th>' +
            '</tr></thead><tbody>';
        data.events.forEach(ev => {
            const materialReward = [
                ev.rewardHolz ? `${ev.rewardHolz} Holz` : '',
                ev.rewardFell ? `${ev.rewardFell} Fell` : '',
                ev.rewardMetall ? `${ev.rewardMetall} Metall` : '',
                ev.rewardPigment ? `${ev.rewardPigment} Pigment` : '',
            ].filter(Boolean).join(', ');
            const season = ev.seasonId !== null ? seasonsById[ev.seasonId] : null;
            const seasonLabel = season ? escapeHtml(season.name) + (ev.isFinale ? ' ⭐ Finale' : '') : '-';
            html += `
                <tr data-event-id="${ev.id}">
                    <td class="admin-name-cell" data-label="Name">${escapeHtml(ev.name)}${ev.autoGenerated ? ' <span class="admin-auto-badge">automatisch</span>' : ''}</td>
                    <td data-label="Stufe">${ev.tier}</td>
                    <td data-label="Termin">${escapeHtml(formatServerDatetime(ev.slotAt))}</td>
                    <td data-label="Bewerbungsfrist">${escapeHtml(formatServerDatetime(ev.applicationDeadline))}</td>
                    <td data-label="Bedingungen">min. ${ev.minMembers} Mitglieder, ${escapeHtml(qualityLabel(ev.minEquipmentQuality))}</td>
                    <td data-label="Belohnung">${ev.rewardCredits} Kasse, ${ev.rewardReputation} Ansehen${materialReward ? ', ' + materialReward : ''}</td>
                    <td data-label="Plätze">${ev.maxWinners}</td>
                    <td data-label="Bewerbungen">${ev.applicationCount}</td>
                    <td data-label="Saison">${seasonLabel}</td>
                    <td data-label="Status">${ev.resolved ? 'entschieden' : 'offen'}</td>
                    <td data-label=""><button class="btn danger admin-danger-btn" data-delete-event="${ev.id}">Löschen</button></td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';
        panel.innerHTML = html;
    }

    async function createEvent() {
        const seasonValue = el('admin-event-season').value;
        const fields = {
            name: el('admin-event-name').value.trim(),
            tier: parseInt(el('admin-event-tier').value, 10),
            slotAt: localDatetimeToUtcIso(el('admin-event-slot-at').value),
            applicationDeadline: localDatetimeToUtcIso(el('admin-event-deadline').value),
            minMembers: parseInt(el('admin-event-min-members').value, 10) || 0,
            minEquipmentQuality: parseInt(el('admin-event-min-quality').value, 10),
            maxWinners: parseInt(el('admin-event-max-winners').value, 10) || 1,
            rewardCredits: parseInt(el('admin-event-reward-credits').value, 10) || 0,
            rewardReputation: parseInt(el('admin-event-reward-reputation').value, 10) || 0,
            rewardHolz: parseInt(el('admin-event-reward-holz').value, 10) || 0,
            rewardFell: parseInt(el('admin-event-reward-fell').value, 10) || 0,
            rewardMetall: parseInt(el('admin-event-reward-metall').value, 10) || 0,
            rewardPigment: parseInt(el('admin-event-reward-pigment').value, 10) || 0,
            seasonId: seasonValue ? parseInt(seasonValue, 10) : null,
            isFinale: el('admin-event-is-finale').checked,
        };
        if (!fields.name || !fields.slotAt || !fields.applicationDeadline) {
            showToast('Name, Termin und Bewerbungsfrist ausfüllen');
            return;
        }
        try {
            await adminFetch('/admin/events/create', { method: 'POST', body: fields });
            showToast('Veröffentlicht');
            loadEvents();
        } catch (e) {
            showToast(e.message);
        }
    }

    async function deleteEvent(id) {
        if (!confirm('Diese Veranstaltung wirklich unwiderruflich löschen?')) return;
        try {
            await adminFetch('/admin/events/delete', { method: 'POST', body: { id } });
            showToast('Gelöscht');
            loadEvents();
        } catch (e) {
            showToast(e.message);
        }
    }

    // --- Solo-Läufe (individuelle Vorstufe vor Vereinsgründung) -------------------------------

    async function loadSoloLaeufe() {
        const panel = el('admin-tab-solo-lauf');
        panel.innerHTML = '<p class="hint">Lädt…</p>';
        let data;
        try {
            data = await adminFetch('/admin/solo-laeufe');
        } catch (e) {
            panel.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
            return;
        }

        let html = `
            <div class="admin-announcement-form admin-event-form">
                <input id="admin-solo-name" type="text" maxlength="80" placeholder="Name (z.B. Erster Schritt im Schnee)">
                <label>Termin <input id="admin-solo-slot-at" type="datetime-local"></label>
                <label>Bewerbungsfrist <input id="admin-solo-deadline" type="datetime-local"></label>
                <label>Min. Ausrüstungsqualität
                    <select id="admin-solo-min-quality">
                        <option value="0">keine Anforderung</option>
                        <option value="1">einfach</option>
                    </select>
                </label>
                <label>Belohnung Holz <input id="admin-solo-reward-holz" type="number" min="0" value="0"></label>
                <label>Belohnung Fell <input id="admin-solo-reward-fell" type="number" min="0" value="0"></label>
                <label>Belohnung Metall <input id="admin-solo-reward-metall" type="number" min="0" value="0"></label>
                <label>Belohnung Pigment <input id="admin-solo-reward-pigment" type="number" min="0" value="0"></label>
                <button class="btn primary" id="admin-solo-create-btn">Veröffentlichen</button>
            </div>
        `;

        html += '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>' +
            '<th>Name</th><th>Termin</th><th>Bewerbungsfrist</th><th>Bedingung</th>' +
            '<th>Belohnung</th><th>Bewerbungen</th><th>Status</th><th></th>' +
            '</tr></thead><tbody>';
        data.soloLaeufe.forEach(s => {
            const materialReward = [
                s.rewardHolz ? `${s.rewardHolz} Holz` : '',
                s.rewardFell ? `${s.rewardFell} Fell` : '',
                s.rewardMetall ? `${s.rewardMetall} Metall` : '',
                s.rewardPigment ? `${s.rewardPigment} Pigment` : '',
            ].filter(Boolean).join(', ');
            html += `
                <tr data-solo-lauf-id="${s.id}">
                    <td class="admin-name-cell" data-label="Name">${escapeHtml(s.name)}${s.autoGenerated ? ' <span class="admin-auto-badge">automatisch</span>' : ''}</td>
                    <td data-label="Termin">${escapeHtml(formatServerDatetime(s.slotAt))}</td>
                    <td data-label="Bewerbungsfrist">${escapeHtml(formatServerDatetime(s.applicationDeadline))}</td>
                    <td data-label="Bedingung">${escapeHtml(qualityLabel(s.minEquipmentQuality))}</td>
                    <td data-label="Belohnung">${materialReward || '-'}</td>
                    <td data-label="Bewerbungen">${s.applicationCount}</td>
                    <td data-label="Status">${s.resolved ? 'entschieden' : 'offen'}</td>
                    <td data-label=""><button class="btn danger admin-danger-btn" data-delete-solo-lauf="${s.id}">Löschen</button></td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';
        panel.innerHTML = html;
    }

    async function createSoloLauf() {
        const fields = {
            name: el('admin-solo-name').value.trim(),
            slotAt: localDatetimeToUtcIso(el('admin-solo-slot-at').value),
            applicationDeadline: localDatetimeToUtcIso(el('admin-solo-deadline').value),
            minEquipmentQuality: parseInt(el('admin-solo-min-quality').value, 10),
            rewardHolz: parseInt(el('admin-solo-reward-holz').value, 10) || 0,
            rewardFell: parseInt(el('admin-solo-reward-fell').value, 10) || 0,
            rewardMetall: parseInt(el('admin-solo-reward-metall').value, 10) || 0,
            rewardPigment: parseInt(el('admin-solo-reward-pigment').value, 10) || 0,
        };
        if (!fields.name || !fields.slotAt || !fields.applicationDeadline) {
            showToast('Name, Termin und Bewerbungsfrist ausfüllen');
            return;
        }
        try {
            await adminFetch('/admin/solo-laeufe/create', { method: 'POST', body: fields });
            showToast('Veröffentlicht');
            loadSoloLaeufe();
        } catch (e) {
            showToast(e.message);
        }
    }

    async function deleteSoloLauf(id) {
        if (!confirm('Diesen Solo-Lauf wirklich unwiderruflich löschen?')) return;
        try {
            await adminFetch('/admin/solo-laeufe/delete', { method: 'POST', body: { id } });
            showToast('Gelöscht');
            loadSoloLaeufe();
        } catch (e) {
            showToast(e.message);
        }
    }

    // --- Saisons (laufen auf ein Finale-Event zu, siehe admin-event-is-finale oben) ------------

    async function loadSeasons() {
        const panel = el('admin-tab-seasons');
        panel.innerHTML = '<p class="hint">Lädt…</p>';
        let data;
        try {
            data = await adminFetch('/admin/seasons');
        } catch (e) {
            panel.innerHTML = `<p class="error-text">${escapeHtml(e.message)}</p>`;
            return;
        }

        let html = `
            <div class="admin-announcement-form admin-event-form">
                <input id="admin-season-name" type="text" maxlength="80" placeholder="Name (z.B. Saison 2026/27)">
                <label>Start <input id="admin-season-starts-at" type="datetime-local"></label>
                <label>Ende (nur Anzeige/Countdown) <input id="admin-season-ends-at" type="datetime-local"></label>
                <label>Bonus Platz 1 - Kasse <input id="admin-season-bonus-credits-1" type="number" min="0" value="0"></label>
                <label>Bonus Platz 1 - Ansehen <input id="admin-season-bonus-reputation-1" type="number" min="0" value="0"></label>
                <label>Bonus Platz 2 - Kasse <input id="admin-season-bonus-credits-2" type="number" min="0" value="0"></label>
                <label>Bonus Platz 2 - Ansehen <input id="admin-season-bonus-reputation-2" type="number" min="0" value="0"></label>
                <label>Bonus Platz 3 - Kasse <input id="admin-season-bonus-credits-3" type="number" min="0" value="0"></label>
                <label>Bonus Platz 3 - Ansehen <input id="admin-season-bonus-reputation-3" type="number" min="0" value="0"></label>
                <button class="btn primary" id="admin-season-create-btn">Anlegen</button>
            </div>
        `;

        html += '<div class="admin-table-wrap"><table class="admin-table"><thead><tr>' +
            '<th>Name</th><th>Start</th><th>Ende</th><th>Bonus Platz 1/2/3 (Kasse)</th><th>Bonus Platz 1/2/3 (Ansehen)</th>' +
            '<th>Status</th><th></th>' +
            '</tr></thead><tbody>';
        data.seasons.forEach(s => {
            html += `
                <tr data-season-id="${s.id}">
                    <td class="admin-name-cell" data-label="Name">${escapeHtml(s.name)}</td>
                    <td data-label="Start">${escapeHtml(formatServerDatetime(s.startsAt))}</td>
                    <td data-label="Ende">${s.endsAt ? escapeHtml(formatServerDatetime(s.endsAt)) : '-'}</td>
                    <td data-label="Bonus (Kasse)">${s.bonusCreditsRank1} / ${s.bonusCreditsRank2} / ${s.bonusCreditsRank3}</td>
                    <td data-label="Bonus (Ansehen)">${s.bonusReputationRank1} / ${s.bonusReputationRank2} / ${s.bonusReputationRank3}</td>
                    <td data-label="Status">${s.resolved ? 'abgeschlossen' : 'läuft'}</td>
                    <td data-label=""><button class="btn danger admin-danger-btn" data-delete-season="${s.id}">Löschen</button></td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';
        panel.innerHTML = html;
    }

    async function createSeason() {
        const fields = {
            name: el('admin-season-name').value.trim(),
            startsAt: localDatetimeToUtcIso(el('admin-season-starts-at').value),
            endsAt: el('admin-season-ends-at').value ? localDatetimeToUtcIso(el('admin-season-ends-at').value) : null,
            bonusCreditsRank1: parseInt(el('admin-season-bonus-credits-1').value, 10) || 0,
            bonusCreditsRank2: parseInt(el('admin-season-bonus-credits-2').value, 10) || 0,
            bonusCreditsRank3: parseInt(el('admin-season-bonus-credits-3').value, 10) || 0,
            bonusReputationRank1: parseInt(el('admin-season-bonus-reputation-1').value, 10) || 0,
            bonusReputationRank2: parseInt(el('admin-season-bonus-reputation-2').value, 10) || 0,
            bonusReputationRank3: parseInt(el('admin-season-bonus-reputation-3').value, 10) || 0,
        };
        if (!fields.name || !fields.startsAt) {
            showToast('Name und Start ausfüllen');
            return;
        }
        try {
            await adminFetch('/admin/seasons/create', { method: 'POST', body: fields });
            showToast('Angelegt');
            loadSeasons();
        } catch (e) {
            showToast(e.message);
        }
    }

    async function deleteSeason(id) {
        if (!confirm('Diese Saison wirklich unwiderruflich löschen? Zugehörige Events verlieren die Saison-Zuordnung.')) return;
        try {
            await adminFetch('/admin/seasons/delete', { method: 'POST', body: { id } });
            showToast('Gelöscht');
            loadSeasons();
        } catch (e) {
            showToast(e.message);
        }
    }

    // --- Events --------------------------------------------------------------

    el('admin-login-submit').addEventListener('click', async () => {
        const password = el('admin-password').value;
        el('admin-login-error').textContent = '';
        try {
            const data = await adminFetch('/admin/login', { method: 'POST', body: { password } });
            setToken(data.token);
            el('admin-password').value = '';
            showMain();
        } catch (e) {
            el('admin-login-error').textContent = e.message;
        }
    });

    el('admin-password').addEventListener('keydown', evt => {
        if (evt.key === 'Enter') el('admin-login-submit').click();
    });

    el('admin-logout-btn').addEventListener('click', () => {
        clearToken();
        showLogin();
    });

    document.querySelectorAll('.admin-nav [data-admin-tab]').forEach(btn => {
        btn.addEventListener('click', () => switchTab(btn.dataset.adminTab));
    });

    el('admin-tab-players').addEventListener('click', evt => {
        const saveBtn = evt.target.closest('[data-save-player]');
        if (saveBtn) savePlayer(parseInt(saveBtn.dataset.savePlayer, 10), saveBtn.closest('tr'));

        const deleteBtn = evt.target.closest('[data-delete-player]');
        if (deleteBtn) deletePlayer(parseInt(deleteBtn.dataset.deletePlayer, 10));
    });

    el('admin-tab-clubs').addEventListener('click', evt => {
        const saveBtn = evt.target.closest('[data-save-club]');
        if (saveBtn) saveClub(parseInt(saveBtn.dataset.saveClub, 10), saveBtn.closest('tr'));

        const chatBtn = evt.target.closest('[data-show-chat]');
        if (chatBtn) showClubChat(parseInt(chatBtn.dataset.showChat, 10), chatBtn.dataset.chatName);
    });

    el('admin-tab-catalog').addEventListener('click', evt => {
        const saveBtn = evt.target.closest('[data-save-level]');
        if (saveBtn) saveLevel(parseInt(saveBtn.dataset.saveLevel, 10), saveBtn.closest('tr'));
    });

    el('admin-tab-config').addEventListener('click', evt => {
        const saveBtn = evt.target.closest('[data-save-config]');
        if (saveBtn) saveConfig(saveBtn.dataset.saveConfig, saveBtn.closest('tr'));
    });

    el('admin-tab-announcements').addEventListener('click', evt => {
        if (evt.target.closest('#admin-announcement-create-btn')) {
            createAnnouncement();
            return;
        }
        const deleteBtn = evt.target.closest('[data-delete-announcement]');
        if (deleteBtn) deleteAnnouncement(parseInt(deleteBtn.dataset.deleteAnnouncement, 10));
    });

    el('admin-tab-events').addEventListener('click', evt => {
        if (evt.target.closest('#admin-event-create-btn')) {
            createEvent();
            return;
        }
        const deleteBtn = evt.target.closest('[data-delete-event]');
        if (deleteBtn) deleteEvent(parseInt(deleteBtn.dataset.deleteEvent, 10));
    });

    el('admin-tab-solo-lauf').addEventListener('click', evt => {
        if (evt.target.closest('#admin-solo-create-btn')) {
            createSoloLauf();
            return;
        }
        const deleteBtn = evt.target.closest('[data-delete-solo-lauf]');
        if (deleteBtn) deleteSoloLauf(parseInt(deleteBtn.dataset.deleteSoloLauf, 10));
    });

    el('admin-tab-seasons').addEventListener('click', evt => {
        if (evt.target.closest('#admin-season-create-btn')) {
            createSeason();
            return;
        }
        const deleteBtn = evt.target.closest('[data-delete-season]');
        if (deleteBtn) deleteSeason(parseInt(deleteBtn.dataset.deleteSeason, 10));
    });

    if (getToken()) {
        showMain();
    } else {
        showLogin();
    }
})();
