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
                    <td data-label=""><button class="btn primary admin-save-btn" data-save-club="${c.id}">Speichern</button></td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';
        panel.innerHTML = html;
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
            '<th>Pigment</th><th>Craft-Sek.</th><th>Leistungswert</th><th></th>' +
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

    if (getToken()) {
        showMain();
    } else {
        showLogin();
    }
})();
