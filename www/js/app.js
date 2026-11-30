(() => {
    let state = null;
    let activeTab = 'verein';
    let selectedGender = 'maennlich';

    // --- Vereinschat (Polling statt WebSocket) --------------------------------
    let chatMessages = [];
    let chatLastId = 0;
    let chatClubId = null;
    let chatDraft = '';
    let chatPollTimer = null;

    // Einfache, stilisierte Silhouetten statt Fotos/KI-Bildern - bewusst abstrakt, damit sie zur
    // Linien-/Flächen-Optik des restlichen UI passen und nicht wie eingeklebte Fremdbilder wirken
    // (Lehre aus dem gescheiterten Starforge-Sprite-Versuch). Zeigt den "noch ganz normalen
    // Menschen" vor der ersten eigenen Perchten-Ausrüstung.
    const AVATAR_SVG = {
        maennlich: `<svg viewBox="0 0 140 220" xmlns="http://www.w3.org/2000/svg">
            <path class="avatar-hair" d="M46 32 Q70 14 94 32 Q90 22 70 20 Q50 22 46 32 Z"/>
            <circle class="avatar-head" cx="70" cy="44" r="26"/>
            <rect class="avatar-body" x="44" y="70" width="52" height="68" rx="8"/>
            <rect class="avatar-legs" x="47" y="136" width="19" height="64" rx="4"/>
            <rect class="avatar-legs" x="74" y="136" width="19" height="64" rx="4"/>
            <rect class="avatar-shoes" x="45" y="194" width="22" height="10" rx="3"/>
            <rect class="avatar-shoes" x="73" y="194" width="22" height="10" rx="3"/>
        </svg>`,
        weiblich: `<svg viewBox="0 0 140 220" xmlns="http://www.w3.org/2000/svg">
            <path class="avatar-hair" d="M44 30 Q70 8 96 30 Q92 18 70 16 Q48 18 44 30 Z"/>
            <path class="avatar-hair" d="M44 30 Q38 68 50 98 L44 98 Q30 58 44 30 Z"/>
            <path class="avatar-hair" d="M96 30 Q102 68 90 98 L96 98 Q110 58 96 30 Z"/>
            <circle class="avatar-head" cx="70" cy="44" r="26"/>
            <path class="avatar-body" d="M50 70 L90 70 L106 198 L34 198 Z"/>
            <rect class="avatar-shoes" x="42" y="196" width="22" height="10" rx="3"/>
            <rect class="avatar-shoes" x="76" y="196" width="22" height="10" rx="3"/>
        </svg>`,
    };

    // Überlagerungen statt komplett neuer Bilder pro Ausrüstungsstand - zeigen auf derselben
    // Silhouette, dass der "normale Mensch" jetzt eine eigene Maske trägt (geschnitzte Hörner +
    // dunkleres Gesicht) bzw. ein Fell umgelegt hat (zottelige Schulterpartie).
    const AVATAR_OVERLAY_MASKE =
        `<polygon class="avatar-mask-horn" points="58,22 53,4 65,20"/>
         <polygon class="avatar-mask-horn" points="82,22 87,4 75,20"/>
         <ellipse class="avatar-mask-face" cx="70" cy="47" rx="19" ry="21"/>`;
    const AVATAR_OVERLAY_FELL =
        `<path class="avatar-fur" d="M40 70 L49 58 L56 71 L63 56 L70 71 L77 56 L84 71 L91 58 L100 70 L100 82 L40 82 Z"/>`;

    // Echte Bild-Layer (Kopf+Körper, an der Halsnaht ausgerichtet) - bisher nur für "männlich"
    // vorhanden. Für "weiblich" bleibt die abstrakte SVG-Silhouette aktiv, bis auch dafür echte
    // Assets da sind - lieber konsistent abstrakt als ein halbfertiges Bild-/Silhouetten-Gemisch
    // (gleiche Lehre wie beim Starforge-Sprite-Versuch: nichts Unpassendes zusammenmischen).
    const REAL_AVATAR_ASSETS = {
        maennlich: {
            body: 'img/avatar/basis_koerper.png',
            head: 'img/avatar/kopf_basis.png',
            // Maske ERSETZT den Kopf (deckt ihn komplett ab), statt ihn zu überlagern - wie im
            // ursprünglichen Ebenen-Konzept vorgesehen. Bisher nur Qualitätsstufe 1 ("Märzen-
            // Loavn") als echtes Bild vorhanden; 2/3 fallen (noch) auf den Kopf zurück.
            maske: { 1: 'img/avatar/maerzen_loavn.png' },
            // Fell liegt als eigenes Ebenen-Bild VOR dem Kopf/Körper (Reihenfolge wie im
            // ursprünglichen Ebenen-Konzept: Basis-Körper -> Kopf -> Fell -> Maske), bereits auf
            // dieselbe 550x872-Leinwand ausgerichtet (Schulterbreite+Position per Debug-Overlay
            // kalibriert, siehe Projekt-Memory).
            fell: 'img/avatar/fell_layer.png',
        },
        weiblich: { body: 'img/avatar/basis_koerper_w.png', head: 'img/avatar/kopf_basis_w.png' },
    };

    /** Höchste besessene Maske-Qualitätsstufe, oder 0 wenn keine Maske vorhanden ist. */
    function bestMaskeQuality(list, kindMap) {
        let best = 0;
        (list || []).forEach(e => {
            const kind = e.type || kindMap[e.equipmentTypeId];
            if (kind === 'maske' && e.qualityLevel > best) best = e.qualityLevel;
        });
        return best;
    }

    function buildAvatarMarkup(gender, maskeQuality, hasFell) {
        const real = REAL_AVATAR_ASSETS[gender];
        if (real) {
            const maskeSrc = real.maske && real.maske[maskeQuality];
            const headLayer = maskeSrc
                ? `<img class="avatar-real-layer" src="${maskeSrc}" alt="">`
                : `<img class="avatar-real-layer" src="${real.head}" alt="">`;
            // Fell nur für "männlich" als echtes Bild vorhanden - "weiblich" hat noch kein
            // Fell-Layer, bleibt also vorerst ohne Überlagerung (Ausrüstungsstand steht dann
            // weiterhin als Text daneben, siehe renderOnboarding/renderVereinTab).
            const fellLayer = (hasFell && real.fell)
                ? `<img class="avatar-real-layer" src="${real.fell}" alt="">`
                : '';

            return `<div class="avatar-real">
                <img class="avatar-real-layer" src="${real.body}" alt="">
                ${fellLayer}
                ${headLayer}
            </div>`;
        }

        const base = AVATAR_SVG[gender] || AVATAR_SVG.maennlich;
        const overlay = (hasFell ? AVATAR_OVERLAY_FELL : '') + (maskeQuality ? AVATAR_OVERLAY_MASKE : '');
        return base.replace('</svg>', overlay + '</svg>');
    }

    function typeIdToKindMap() {
        const map = {};
        (state.equipmentCatalog || []).forEach(e => { map[e.equipmentTypeId] = e.kind; });
        return map;
    }

    function equipmentHasKind(list, kind, kindMap) {
        return (list || []).some(e => (e.type || kindMap[e.equipmentTypeId]) === kind);
    }

    const el = id => document.getElementById(id);

    function showToast(message) {
        const toast = el('toast');
        toast.textContent = message;
        toast.classList.add('visible');
        setTimeout(() => toast.classList.remove('visible'), 2200);
    }

    // --- Admin-Ankündigung - einmal weggeklickt, merkt sich NUR dieses Gerät die ID (localStorage),
    // kein serverseitiger Lesestatus nötig für eine reine Info-Durchsage.
    function dismissedAnnouncementId() {
        try {
            return parseInt(localStorage.getItem('pt_dismissed_announcement_id') || '0', 10);
        } catch (e) {
            return 0;
        }
    }

    function dismissAnnouncement(id) {
        try {
            localStorage.setItem('pt_dismissed_announcement_id', String(id));
        } catch (e) { /* privater Modus o.ä. - Banner käme beim nächsten Laden erneut */ }
    }

    function renderAnnouncementBanner() {
        const banner = el('announcement-banner');
        const latest = (state.announcements || [])[0];
        if (!latest || latest.id <= dismissedAnnouncementId()) {
            banner.classList.add('hidden');
            banner.innerHTML = '';
            return;
        }
        banner.innerHTML = `
            <strong>${escapeHtml(latest.title)}</strong>
            <span>${escapeHtml(latest.body)}</span>
            <button id="announcement-dismiss-btn" aria-label="Schließen">&times;</button>
        `;
        banner.classList.remove('hidden');
    }

    function qualityName(level) {
        return { 1: 'einfach', 2: 'geschnitzt', 3: 'meisterhaft' }[level] || ('Q' + level);
    }

    function roleName(role) {
        return {
            treiber: 'Treiber', kappler: 'Kappler', fackeltraeger: 'Fackelträger',
            musikant: 'Musikant', vorsteher: 'Vorsteher',
        }[role] || role;
    }

    function formatCountdown(epochSeconds) {
        const diff = epochSeconds - Math.floor(Date.now() / 1000);
        if (diff <= 0) return 'fertig';
        const m = Math.floor(diff / 60);
        const s = diff % 60;
        return m > 0 ? `noch ${m}m ${s}s` : `noch ${s}s`;
    }

    function statusTag(status) {
        const label = { available: 'verfügbar', injured: 'verletzt', training: 'im Training' }[status] || status;
        return `<span class="status-tag ${status}">${label}</span>`;
    }

    async function refresh() {
        try {
            state = await Api.get('/state');
        } catch (e) {
            if (e instanceof ApiError && e.status === 401) {
                showLogin();
                return;
            }
            showToast(e.message || 'Fehler beim Laden');
            return;
        }
        render();
    }

    function showLogin() {
        el('login-screen').classList.remove('hidden');
        el('onboarding-screen').classList.add('hidden');
        el('main-screen').classList.add('hidden');
        hideShop();
    }

    function render() {
        if (!state) return;

        renderAnnouncementBanner();

        if (state.role === null) {
            el('login-screen').classList.add('hidden');
            el('main-screen').classList.add('hidden');
            // Shop ist ein eigener Bildschirm - wenn er gerade offen ist, nicht von einem
            // zwischenzeitlichen refresh() (z.B. nach einem Kauf) wieder verdeckt werden lassen.
            if (el('shop-screen').classList.contains('hidden')) {
                el('onboarding-screen').classList.remove('hidden');
            }
            renderOnboarding();
            return;
        }

        el('login-screen').classList.add('hidden');
        el('onboarding-screen').classList.add('hidden');
        el('main-screen').classList.remove('hidden');
        el('main-screen').style.display = 'flex';
        hideShop();

        const club = state.club;
        el('res-holz').textContent = club.holz;
        el('res-fell').textContent = club.fell;
        el('res-metall').textContent = club.metall;
        el('res-pigment').textContent = club.pigment;
        el('res-credits').textContent = club.credits;
        el('res-reputation').textContent = club.reputation;

        const badge = el('badge-verein');
        if (state.role === 'obmann' && state.applications && state.applications.length > 0) {
            badge.textContent = state.applications.length;
            badge.classList.remove('hidden');
        } else {
            badge.classList.add('hidden');
        }

        renderVereinTab();
        renderWerkstattTab();
        renderVeranstaltungenTab();
    }

    function renderOnboarding() {
        el('onboarding-username').textContent = state.player.username;
        const personal = state.personal;
        const kindMap = typeIdToKindMap();
        el('avatar-display').innerHTML = buildAvatarMarkup(
            state.player.gender,
            bestMaskeQuality(personal.equipment, kindMap),
            equipmentHasKind(personal.equipment, 'fell', kindMap)
        );
        const ready = personal.hasMaskeAndFell;

        el('onboarding-hint').textContent = ready
            ? 'Du hast eine eigene Maske und ein Fell - gründe einen Verein oder bewirb dich bei einem bestehenden.'
            : 'Sammle Material und kaufe dir zuerst im Shop eine eigene Maske und ein Fell, bevor du ins Vereinsleben einsteigen kannst.';

        el('p-holz').textContent = personal.holz;
        el('p-fell').textContent = personal.fell;
        el('p-metall').textContent = personal.metall;
        el('p-pigment').textContent = personal.pigment;

        el('club-choice-panel').classList.toggle('hidden', !ready);
        renderShop();

        const list = el('club-list');
        list.innerHTML = '';
        (state.clubs || []).forEach(c => {
            const row = document.createElement('div');
            row.className = 'club-list-item';
            row.innerHTML = `
                <div>
                    <div class="name">${escapeHtml(c.name)}</div>
                    <div class="meta">Level ${c.level} · ${c.memberCount}/${c.memberCap} Mitglieder · Ansehen ${c.reputation}</div>
                </div>
                <button class="btn" data-apply="${c.id}">Bewerben</button>
            `;
            list.appendChild(row);
        });
        if ((state.clubs || []).length === 0) {
            list.innerHTML = '<p class="hint">Noch kein Verein gegründet - sei der Erste.</p>';
        }
    }

    // Eigener Bildschirm (nicht Teil der Sammel-Vorstufe) - aktuell nur der allgemeine Shop vor
    // dem Verein, später soll derselbe Rahmen auch für einen Vereinsshop genutzt werden.
    // Echte Artikelgrafiken für Maske+Fell (freigestellt, auf Icon-Größe skaliert) statt Emoji -
    // die übrigen Ausrüstungsarten haben noch keine echten Bilder, bleiben also vorerst bei Emoji.
    const SHOP_IMAGE_BY_KIND = {
        maske: 'img/shop/maske.png', fell: 'img/shop/fell.png',
    };
    const SHOP_ICON_BY_KIND = {
        maske: '🎭', fell: '🧥', schellen: '🔔', kette: '⛓️', fackel: '🔥',
    };

    function renderShop() {
        if (!state || !state.personal) return;
        const personal = state.personal;

        const catalog = state.equipmentCatalog || [];
        const maskeType = catalog.find(e => e.kind === 'maske' && e.qualityLevel === 1);
        const fellType = catalog.find(e => e.kind === 'fell' && e.qualityLevel === 1);

        const ownedCountByType = {};
        (personal.equipment || []).forEach(e => {
            ownedCountByType[e.equipmentTypeId] = (ownedCountByType[e.equipmentTypeId] || 0) + 1;
        });

        const items = el('shop-items');
        items.innerHTML = '';
        [maskeType, fellType].filter(Boolean).forEach(opt => {
            const cost = [
                opt.costHolz ? `${opt.costHolz}🪵` : '',
                opt.costFell ? `${opt.costFell}🦫` : '',
                opt.costMetall ? `${opt.costMetall}⚒️` : '',
                opt.costPigment ? `${opt.costPigment}🎨` : '',
            ].filter(Boolean).join(' ');
            const owned = ownedCountByType[opt.equipmentTypeId] || 0;
            const image = SHOP_IMAGE_BY_KIND[opt.kind];
            const iconMarkup = image
                ? `<img class="shop-card-image" src="${image}" alt="">`
                : `<div class="shop-card-icon">${SHOP_ICON_BY_KIND[opt.kind] || '📦'}</div>`;
            const card = document.createElement('div');
            card.className = 'shop-card';
            card.innerHTML = `
                ${owned > 0 ? `<span class="shop-card-badge">✓ ${owned > 1 ? owned + '×' : ''} Gekauft</span>` : ''}
                ${iconMarkup}
                <div class="row-title">${escapeHtml(opt.name)}</div>
                <div class="row-sub">${cost}</div>
                <button class="btn primary shop-card-buy" data-personal-craft="${opt.equipmentTypeId}">Kaufen</button>
            `;
            items.appendChild(card);
        });
    }

    function showShop() {
        el('onboarding-screen').classList.add('hidden');
        el('shop-screen').classList.remove('hidden');
        renderShop();
    }

    function hideShop() {
        el('shop-screen').classList.add('hidden');
        if (state && state.role === null) {
            el('onboarding-screen').classList.remove('hidden');
        }
    }

    function stopChatPolling() {
        if (chatPollTimer) {
            clearInterval(chatPollTimer);
            chatPollTimer = null;
        }
    }

    function renderChatMessagesInto() {
        const container = el('club-chat-messages');
        if (!container) return;
        container.innerHTML = chatMessages.length > 0
            ? chatMessages.map(m => `
                <div class="chat-msg${m.playerId === state.player.id ? ' own' : ''}">
                    <span class="chat-msg-author">${escapeHtml(m.username)}</span>
                    <span class="chat-msg-body">${escapeHtml(m.body)}</span>
                </div>
            `).join('')
            : '<p class="hint">Noch keine Nachrichten.</p>';
        container.scrollTop = container.scrollHeight;
    }

    async function pollClubChat() {
        try {
            const data = await Api.get(`/club/chat/messages?afterId=${chatLastId}`);
            if (data.messages && data.messages.length > 0) {
                chatMessages.push(...data.messages);
                chatLastId = data.messages[data.messages.length - 1].id;
                renderChatMessagesInto();
            }
        } catch (e) { /* Chat ist nicht kritisch - kein Toast bei jedem fehlgeschlagenen Poll */ }
    }

    function startChatPolling() {
        stopChatPolling();
        chatPollTimer = setInterval(pollClubChat, 5000);
    }

    /** Setzt den Nachrichtenverlauf zurück, wenn der Spieler (nach Austritt/Beitritt) in einem
        anderen Verein landet - sonst würden Nachrichten des alten Vereins weiter angezeigt. */
    function ensureChatForClub(clubId) {
        if (chatClubId === clubId) return;
        chatClubId = clubId;
        chatMessages = [];
        chatLastId = 0;
        pollClubChat();
    }

    async function sendClubChatMessage() {
        const input = el('club-chat-input');
        if (!input) return;
        const body = input.value.trim();
        if (!body) return;
        input.value = '';
        chatDraft = '';
        try {
            await Api.post('/club/chat/send', { body });
            await pollClubChat();
        } catch (e) {
            showToast(e.message || 'Nachricht konnte nicht gesendet werden');
        }
    }

    function renderVereinTab() {
        const existingChatInput = el('club-chat-input');
        if (existingChatInput) chatDraft = existingChatInput.value;

        const club = state.club;
        const kindMap = typeIdToKindMap();
        const ownEquipment = (club.equipment || []).filter(e => state.membership && e.assignedMemberId === state.membership.id);
        const avatarMarkup = buildAvatarMarkup(
            state.player.gender,
            bestMaskeQuality(ownEquipment, kindMap),
            equipmentHasKind(ownEquipment, 'fell', kindMap)
        );

        let html = `
            <div class="panel" style="text-align: center;">
                <div id="avatar-display-main">${avatarMarkup}</div>
                <div class="row-sub">Dein Auftritt als ${state.membership ? roleName(state.membership.role) : '...'}</div>
            </div>
            <div class="panel">
                <h2>${escapeHtml(club.name)}</h2>
                <div class="row-sub">Level ${club.level} · Werkstatt Lv. ${club.workshopLevel} ·
                    ${club.members.length}/${club.memberCap} Mitglieder</div>
            </div>
        `;

        if (state.role === 'obmann' && state.applications && state.applications.length > 0) {
            html += '<div class="panel"><h2>Offene Bewerbungen</h2>';
            state.applications.forEach(a => {
                const preview = a.previewEquipmentName
                    ? `${escapeHtml(a.previewEquipmentName)} (${qualityName(a.previewQualityLevel)})`
                    : 'keine Maske gezeigt';
                html += `
                    <div class="application-row">
                        <div class="row-main">
                            <span class="row-title">${escapeHtml(a.username)}</span>
                            <span class="row-sub">möchte ${roleName(a.requestedRole)} werden · Maske: ${preview}</span>
                        </div>
                        <div class="btn-row">
                            <button class="btn primary" data-decide="${a.id}" data-accept="1">Annehmen</button>
                            <button class="btn danger" data-decide="${a.id}" data-accept="0">Ablehnen</button>
                        </div>
                    </div>
                `;
            });
            html += '</div>';
        }

        html += '<div class="panel"><h2>Mitglieder</h2>';
        if (club.members.length === 0) {
            html += '<p class="hint">Noch keine Mitglieder.</p>';
        }
        club.members.forEach(m => {
            html += `
                <div class="member-row">
                    <div class="row-main">
                        <span class="row-title">${roleName(m.role)}</span>
                        <span class="row-sub">Level ${m.level}</span>
                    </div>
                    ${statusTag(m.status)}
                </div>
            `;
        });
        html += '</div>';

        html += `
            <div class="panel">
                <h2>Vereinschat</h2>
                <div class="chat-messages" id="club-chat-messages"></div>
                <div class="chat-input-row">
                    <input id="club-chat-input" type="text" maxlength="500" placeholder="Nachricht an den Verein..." value="${escapeHtml(chatDraft)}">
                    <button class="btn primary" id="club-chat-send-btn">Senden</button>
                </div>
            </div>
        `;

        el('tab-verein').innerHTML = html;
        ensureChatForClub(club.id);
        renderChatMessagesInto();
        if (activeTab === 'verein') startChatPolling();
    }

    function renderWerkstattTab() {
        const club = state.club;
        const catalog = state.equipmentCatalog || [];
        const byType = {};
        catalog.forEach(e => {
            byType[e.equipmentTypeId] = byType[e.equipmentTypeId] || { name: e.name, kind: e.kind, levels: [] };
            byType[e.equipmentTypeId].levels.push(e);
        });

        let html = '';

        // Für JEDES Mitglied sichtbar (nicht nur den Obmann) - die Minispiele sind die aktive
        // Beschäftigung neben der passiven Grundproduktion, Belohnung landet direkt im
        // gemeinsamen Vereins-Rohstoffpool (siehe GameEngine::creditResource()).
        html += `
            <div class="panel">
                <h2>Rohstoffe für den Verein sammeln</h2>
                <div class="btn-row" style="flex-wrap: wrap;">
                    <button class="btn" id="chop-open-btn">🪓 Holz spalten</button>
                    <button class="btn" id="fell-open-btn">🦫 Fell striegeln</button>
                    <button class="btn" id="forge-open-btn">⚒️ In der Schmiede</button>
                    <button class="btn" id="colormatch-open-btn">🎨 Farben-Merkspiel</button>
                </div>
            </div>
        `;

        if (state.role === 'obmann') {
            html += '<div class="panel"><h2>Werkstatt - Ausrüstung herstellen</h2><div class="craft-grid">';
            Object.entries(byType).forEach(([typeId, info]) => {
                html += `<div class="craft-card"><div class="row-title">${escapeHtml(info.name)}</div>`;
                info.levels.forEach(lvl => {
                    const cost = [
                        lvl.costHolz ? `${lvl.costHolz}🪵` : '',
                        lvl.costFell ? `${lvl.costFell}🦫` : '',
                        lvl.costMetall ? `${lvl.costMetall}⚒️` : '',
                        lvl.costPigment ? `${lvl.costPigment}🎨` : '',
                    ].filter(Boolean).join(' ');
                    html += `
                        <div class="quality-row">
                            <span>${qualityName(lvl.qualityLevel)} <span class="row-sub">${cost}</span></span>
                            <button class="btn" data-craft="${typeId}" data-quality="${lvl.qualityLevel}">+1</button>
                        </div>
                    `;
                });
                html += '</div>';
            });
            html += '</div></div>';

            if (club.workshopQueue.length > 0) {
                html += '<div class="panel"><h2>In Arbeit</h2>';
                club.workshopQueue.forEach(w => {
                    html += `
                        <div class="queue-row">
                            <div class="row-main">
                                <span class="row-title">${w.quantity}x ${escapeHtml(w.equipmentName)} (${qualityName(w.qualityLevel)})</span>
                            </div>
                            <span class="row-sub">${formatCountdown(w.finishesAt)}</span>
                        </div>
                    `;
                });
                html += '</div>';
            }
        }

        html += '<div class="panel"><h2>Ausrüstungsbestand</h2>';
        if (club.equipment.length === 0) {
            html += '<p class="hint">Noch keine Ausrüstung hergestellt.</p>';
        }
        club.equipment.forEach(eq => {
            const typeInfo = byType[eq.equipmentTypeId];
            const assignedMember = club.members.find(m => m.id === eq.assignedMemberId);
            let assignControl = assignedMember ? `an ${roleName(assignedMember.role)} vergeben` : 'nicht vergeben';
            if (state.role === 'obmann') {
                let options = '<option value="">nicht vergeben</option>';
                club.members.forEach(m => {
                    const sel = m.id === eq.assignedMemberId ? 'selected' : '';
                    options += `<option value="${m.id}" ${sel}>${roleName(m.role)} (Lv. ${m.level})</option>`;
                });
                assignControl = `<select data-assign-equipment="${eq.id}">${options}</select>`;
            }
            html += `
                <div class="equipment-row">
                    <div class="row-main">
                        <span class="row-title">${escapeHtml(typeInfo ? typeInfo.name : '?')} (${qualityName(eq.qualityLevel)})</span>
                        <span class="row-sub">Zustand ${eq.conditionPercent}%</span>
                    </div>
                    ${assignControl}
                </div>
            `;
        });
        html += '</div>';

        if (state.role === 'obmann') {
            html += '<div class="panel"><h2>Training</h2>';
            club.members.forEach(m => {
                const busy = m.status !== 'available';
                const cost = (m.level + 1) * 50;
                html += `
                    <div class="member-row">
                        <div class="row-main">
                            <span class="row-title">${roleName(m.role)} - Level ${m.level}</span>
                            <span class="row-sub">Training auf Lv. ${m.level + 1}: ${cost} Kasse</span>
                        </div>
                        <button class="btn" data-train="${m.id}" ${busy ? 'disabled' : ''}>Training starten</button>
                    </div>
                `;
            });
            html += '</div>';
        }

        el('tab-werkstatt').innerHTML = html;
    }

    function renderVeranstaltungenTab() {
        const events = state.openEvents || [];
        let html = '<div class="panel"><h2>Anstehende Veranstaltungen</h2>';
        if (events.length === 0) {
            html += '<p class="hint">Aktuell keine offenen Veranstaltungen.</p>';
        }
        events.forEach(ev => {
            const materialReward = [
                ev.rewardHolz ? `${ev.rewardHolz}🪵` : '',
                ev.rewardFell ? `${ev.rewardFell}🦫` : '',
                ev.rewardMetall ? `${ev.rewardMetall}⚒️` : '',
                ev.rewardPigment ? `${ev.rewardPigment}🎨` : '',
            ].filter(Boolean).join(' ');
            html += `
                <div class="event-row">
                    <div class="row-main">
                        <span class="row-title">${escapeHtml(ev.name)}</span>
                        <span class="row-sub">min. ${ev.minMembers} Mitglieder, Qualität ab ${qualityName(ev.minEquipmentQuality)} ·
                            Belohnung: ${ev.rewardCredits} Kasse, ${ev.rewardReputation} Ansehen${materialReward ? ', ' + materialReward : ''} ·
                            ${ev.maxWinners} Platz/Plätze</span>
                    </div>
                    ${state.role === 'obmann' ? `<button class="btn primary" data-apply-event="${ev.id}">Bewerben</button>` : ''}
                </div>
            `;
        });
        html += '</div>';
        el('tab-veranstaltungen').innerHTML = html;
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function switchTab(tab) {
        activeTab = tab;
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.nav-btn').forEach(b => b.classList.remove('active'));
        el('tab-' + tab).classList.add('active');
        document.querySelector(`.nav-btn[data-tab="${tab}"]`).classList.add('active');

        if (tab === 'verein') {
            startChatPolling();
        } else {
            stopChatPolling();
        }
    }

    // --- Events -------------------------------------------------------------

    document.querySelectorAll('.gender-choice [data-gender]').forEach(btn => {
        btn.addEventListener('click', () => {
            selectedGender = btn.dataset.gender;
            document.querySelectorAll('.gender-choice [data-gender]').forEach(b => {
                b.classList.toggle('selected', b.dataset.gender === selectedGender);
            });
        });
    });

    el('login-submit').addEventListener('click', async () => {
        const username = el('login-username').value.trim();
        if (!username) {
            el('login-error').textContent = 'Bitte einen Namen eingeben.';
            return;
        }
        try {
            const res = await Api.post('/register', { deviceId: Api.getDeviceId(), username, gender: selectedGender });
            Api.setToken(res.token);
            await refresh();
        } catch (e) {
            el('login-error').textContent = e.message || 'Registrierung fehlgeschlagen';
        }
    });

    el('found-club-submit').addEventListener('click', async () => {
        const name = el('found-club-name').value.trim();
        if (!name) {
            el('onboarding-error').textContent = 'Bitte einen Vereinsnamen eingeben.';
            return;
        }
        try {
            await Api.post('/club/found', { name });
            el('found-club-name').value = '';
            await refresh();
        } catch (e) {
            el('onboarding-error').textContent = e.message || 'Vereinsgründung fehlgeschlagen';
        }
    });

    // Gemeinsame Minispiel-/Sammel-Klicks - werden sowohl auf dem Onboarding-Screen (vor dem
    // ersten Verein, Belohnung landet persönlich) als auch im Werkstatt-Tab (mit Verein,
    // Belohnung landet direkt im Vereins-Rohstoffpool, siehe GameEngine::creditResource())
    // gebraucht - die Minispiele selbst unterscheiden serverseitig nicht zwischen beiden Fällen.
    async function handleMinigameAndGatherClicks(evt) {
        if (evt.target.closest('#chop-open-btn')) {
            ChopMinigame.open(() => refresh());
            return true;
        }

        if (evt.target.closest('#fell-open-btn')) {
            FellMinigame.open(() => refresh());
            return true;
        }

        if (evt.target.closest('#forge-open-btn')) {
            ForgeMinigame.open(() => refresh());
            return true;
        }

        if (evt.target.closest('#colormatch-open-btn')) {
            ColorMatchMinigame.open(() => refresh());
            return true;
        }

        return false;
    }

    el('onboarding-screen').addEventListener('click', async (evt) => {
        if (await handleMinigameAndGatherClicks(evt)) return;

        if (evt.target.closest('#shop-open-btn')) {
            showShop();
        }
    });

    el('tab-werkstatt').addEventListener('click', async (evt) => {
        await handleMinigameAndGatherClicks(evt);
    });

    el('shop-back-btn').addEventListener('click', hideShop);

    el('shop-screen').addEventListener('click', async (evt) => {
        const craftBtn = evt.target.closest('[data-personal-craft]');
        if (craftBtn) {
            try {
                await Api.post('/personal/craft', { equipmentTypeId: parseInt(craftBtn.dataset.personalCraft, 10) });
                showToast('Gekauft!');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Nicht genug Material');
            }
        }
    });

    el('club-list').addEventListener('click', async (evt) => {
        const btn = evt.target.closest('[data-apply]');
        if (!btn) return;
        try {
            await Api.post('/club/apply', { clubId: parseInt(btn.dataset.apply, 10), requestedRole: 'treiber' });
            showToast('Bewerbung geschickt');
            await refresh();
        } catch (e) {
            showToast(e.message || 'Bewerbung fehlgeschlagen');
        }
    });

    document.getElementById('bottom-nav').addEventListener('click', (evt) => {
        const btn = evt.target.closest('.nav-btn');
        if (btn) switchTab(btn.dataset.tab);
    });

    document.getElementById('tab-content').addEventListener('click', async (evt) => {
        if (evt.target.closest('#club-chat-send-btn')) {
            await sendClubChatMessage();
            return;
        }

        const decideBtn = evt.target.closest('[data-decide]');
        if (decideBtn) {
            try {
                await Api.post('/club/applications/decide', {
                    applicationId: parseInt(decideBtn.dataset.decide, 10),
                    accept: decideBtn.dataset.accept === '1',
                });
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
            return;
        }

        const craftBtn = evt.target.closest('[data-craft]');
        if (craftBtn) {
            try {
                await Api.post('/workshop/queue', {
                    equipmentTypeId: parseInt(craftBtn.dataset.craft, 10),
                    qualityLevel: parseInt(craftBtn.dataset.quality, 10),
                    quantity: 1,
                });
                showToast('Werkstatt-Auftrag eingereiht');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
            return;
        }

        const trainBtn = evt.target.closest('[data-train]');
        if (trainBtn) {
            try {
                await Api.post('/training/queue', { memberId: parseInt(trainBtn.dataset.train, 10) });
                showToast('Training gestartet');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
            return;
        }

        const applyEventBtn = evt.target.closest('[data-apply-event]');
        if (applyEventBtn) {
            try {
                await Api.post('/events/apply', { eventId: parseInt(applyEventBtn.dataset.applyEvent, 10) });
                showToast('Bewerbung für Veranstaltung geschickt');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
        }
    });

    document.getElementById('tab-content').addEventListener('keydown', async (evt) => {
        if (evt.target.id === 'club-chat-input' && evt.key === 'Enter') {
            evt.preventDefault();
            await sendClubChatMessage();
        }
    });

    document.getElementById('tab-content').addEventListener('change', async (evt) => {
        const select = evt.target.closest('[data-assign-equipment]');
        if (select) {
            const memberId = select.value ? parseInt(select.value, 10) : null;
            try {
                await Api.post('/equipment/assign', {
                    equipmentId: parseInt(select.dataset.assignEquipment, 10),
                    memberId,
                });
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
        }
    });

    el('announcement-banner').addEventListener('click', (evt) => {
        if (!evt.target.closest('#announcement-dismiss-btn')) return;
        const latest = (state.announcements || [])[0];
        if (latest) dismissAnnouncement(latest.id);
        el('announcement-banner').classList.add('hidden');
    });

    // --- Start ----------------------------------------------------------------

    if (Api.getToken()) {
        refresh();
    } else {
        showLogin();
    }

    setInterval(() => {
        if (Api.getToken() && state) {
            refresh();
        }
    }, 25000);
})();
