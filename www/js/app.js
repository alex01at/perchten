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

    // --- Maske-Baukasten -------------------------------------------------------
    let maskPanelOpen = false;
    // Noch ungespeicherte Live-Vorschau während am Schieberegler gezogen wird (null = "benutze
    // den gespeicherten/Standard-Wert") - getrennt von state.maskTransforms, damit jeder
    // Regler-Tick nicht sofort einen Server-Request auslöst.
    let maskTransformDraft = { horn: null, facepaint: null };
    // Jeder Slot (Hörner/Bemalung) klappt seine Regler-Feinjustierung UNABHÄNGIG auf/zu - sonst
    // blockieren beide gleichzeitig offenen Regler-Blöcke den Blick auf den jeweils anderen Slot,
    // sobald für beide schon eine Variante gewählt ist.
    let maskTransformExpanded = { horn: false, facepaint: false };
    // Welches Mitglied aktuell im "Mitglied ansehen"-Overlay angezeigt wird (null = Overlay zu) -
    // damit refresh() es beim 25s-Poll aktuell halten kann, gleiches Muster wie maskPanelOpen.
    let viewingMemberId = null;
    // Von renderAvatarWithPicker() gesetzt, damit updateAvatarPreview() bei jedem Regler-Tick nur
    // das Avatar-Bild neu zeichnet (nicht das ganze Panel inkl. Regler-Fokus/Drag-Zustand).
    let avatarRenderParams = null;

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
        // fell_layer_w.png: aus dem männlichen fell_layer.png abgeleitet (oberste 17px abgeschnitten,
        // da die weibliche Leinwand mit 855px Höhe 17px kürzer ist als die männliche mit 872px -
        // dadurch sitzt der Kragen an derselben relativen Stelle wie bei Kopf/Körper, per
        // Bounding-Box-Vergleich kalibriert, siehe Projekt-Memory).
        weiblich: { body: 'img/avatar/basis_koerper_w.png', head: 'img/avatar/kopf_basis_w.png', fell: 'img/avatar/fell_layer_w.png' },
    };

    // --- Maske-Baukasten (rein kosmetisch) ------------------------------------------------
    // Erste Varianten sind einfache SVG-Pfade statt Fotos (noch keine fotografischen
    // Einzel-Ebenen für Hörner/Bemalung vorhanden) - Koordinaten im 550x872-Leinwand-Raster der
    // Foto-Layer oben. variantKey-Werte müssen exakt zu mask_variants.variant_key in der DB
    // passen (Migration 013).
    // Koordinaten per Pixel-Analyse von kopf_basis.png kalibriert (Kopf-Bounding-Box x:200-355,
    // y:7-180 auf der 550x872-Leinwand). Hörner wachsen seitlich aus der Schläfengegend (nicht
    // nach oben aus dem Haaransatz - dafür ist praktisch kein Platz, der Foto-Ausschnitt endet
    // nur ~7px über dem Haar), Bemalung sitzt auf den Wangen (~y:100-170).
    const MASK_VARIANT_ART = {
        horn: {
            kurz_gerade: `<path class="avatar-mask-horn-path" d="M213,72 Q175,55 165,30 Q185,25 195,45 Q205,50 213,72 Z M337,72 Q375,55 385,30 Q365,25 355,45 Q345,50 337,72 Z"/>`,
            geschwungen: `<path class="avatar-mask-horn-path" d="M210,75 Q150,65 125,35 Q110,15 130,10 Q145,25 150,45 Q165,35 175,55 Q195,55 210,75 Z M340,75 Q400,65 425,35 Q440,15 420,10 Q405,25 400,45 Q385,35 375,55 Q355,55 340,75 Z"/>`,
            lang_gedreht: `<path class="avatar-mask-horn-path" d="M208,80 Q140,75 100,50 Q70,30 85,10 Q100,20 95,40 Q115,35 120,55 Q140,45 150,60 Q170,55 180,65 Q195,60 208,80 Z M342,80 Q410,75 450,50 Q480,30 465,10 Q450,20 455,40 Q435,35 430,55 Q410,45 400,60 Q380,55 370,65 Q355,60 342,80 Z"/>`,
        },
        facepaint: {
            streifen_schlicht: `<g class="avatar-mask-facepaint-path"><rect x="215" y="100" width="22" height="70" rx="6"/><rect x="313" y="100" width="22" height="70" rx="6"/></g>`,
            punkte: `<g class="avatar-mask-facepaint-path"><circle cx="222" cy="118" r="14"/><circle cx="222" cy="150" r="14"/><circle cx="328" cy="118" r="14"/><circle cx="328" cy="150" r="14"/></g>`,
            zickzack: `<path class="avatar-mask-facepaint-path" d="M212,95 L240,120 L212,145 L240,170 M338,95 L310,120 L338,145 L310,170" stroke-width="16" fill="none"/>`,
        },
    };

    // Köpfe von männlich/weiblich sitzen unterschiedlich auf der 550x872-Leinwand (per
    // Pixel-Analyse: männlich Kopf-bbox y:7-180, weiblich y:0-159, ähnliche Mittelachse x) - die
    // obigen Pfade sind in männlichen Koordinaten entworfen, für weiblich wird reskaliert/
    // verschoben statt zweiter Pfadsatz.
    const MASK_OVERLAY_ANCHOR = {
        maennlich: { tx: 0, ty: 0, s: 1 },
        weiblich: { tx: 32, ty: -6, s: 0.87 },
    };

    // Drehpunkt je Slot (männliche Koordinaten, vor der Gender-Verankerung oben) - freie Drehung
    // (siehe MASK_TRANSFORM_DEFAULT) dreht um diesen Punkt, nicht um den Leinwand-Ursprung, sonst
    // würde die Form bei jeder Drehung quer durchs Bild "schwingen" statt sich an Ort zu drehen.
    const MASK_PIVOT = { horn: { x: 277, y: 60 }, facepaint: { x: 277, y: 135 } };
    const MASK_TRANSFORM_DEFAULT = { offsetX: 0, offsetY: 0, rotation: 0, scale: 1, color: null };

    // Masken-Grundform als echtes Bild (statt gezeichneter Platzhalter-Form) - wird IMMER
    // gezeichnet, sobald mindestens eine Baukasten-Variante gewählt ist (also sobald NICHT mehr
    // der fotografische Legacy-Look gilt). Bereits auf der 550x872-Leinwand ausgerichtet (gleiche
    // Methode wie die echten Kopf-/Körper-Ebenen: Inhalts-Bounding-Box per Skript ermittelt und
    // an dieselbe Position wie maerzen_loavn.png gesetzt). Bringt eigene Haare/Hörner mit - die
    // separat wählbaren Hörner-/Bemalungs-Varianten darunter werden bewusst trotzdem weiter oben
    // gezeichnet (auf Wunsch so entschieden, auch wenn das zu doppelten Hörnern führen kann).
    const MASK_BASE_IMAGE = 'img/avatar/maske_eigenbau_basis.png';

    // Farbauswahl für die Bemalung (nur Bemalung - Hörner bleiben in fester Holzfarbe).
    const MASK_FACEPAINT_DEFAULT_COLOR = '#e2792a';
    const MASK_FACEPAINT_COLORS = [
        { hex: '#e2792a', name: 'Orange' },
        { hex: '#b33a2e', name: 'Rot' },
        { hex: '#2a2015', name: 'Schwarz' },
        { hex: '#e8dcc0', name: 'Weiß' },
        { hex: '#2e4a6b', name: 'Blau' },
    ];

    /** Eine Slot-Ebene (Hörner ODER Bemalung) mit eigenem, frei verschiebbarem/drehbarem/
        skalierbarem Transform, verschachtelt INNERHALB der festen Gender-Verankerung. Die Farbe
        (nur für Bemalung) wird per inline style auf eine umhüllende Gruppe gesetzt - die CSS-Klasse
        auf den einzelnen Formen setzt dafür bewusst KEIN eigenes fill mehr (siehe main.css),
        sonst würde das ererbte inline-style von der spezifischeren Klassenregel überstimmt. */
    function maskOverlayGroup(variantSvg, pivot, transform, fillColor) {
        if (!variantSvg) return '';
        const t = transform || MASK_TRANSFORM_DEFAULT;
        const content = fillColor ? `<g style="fill:${fillColor}">${variantSvg}</g>` : variantSvg;
        return `<g transform="translate(${t.offsetX},${t.offsetY}) rotate(${t.rotation},${pivot.x},${pivot.y}) scale(${t.scale})">${content}</g>`;
    }

    function buildMaskOverlaySvg(gender, hornVariant, facepaintVariant, hornTransform, facepaintTransform) {
        const anchor = MASK_OVERLAY_ANCHOR[gender] || MASK_OVERLAY_ANCHOR.maennlich;
        const facepaintSvg = (facepaintVariant && MASK_VARIANT_ART.facepaint[facepaintVariant]) || '';
        const hornSvg = (hornVariant && MASK_VARIANT_ART.horn[hornVariant]) || '';
        if (!facepaintSvg && !hornSvg) return '';
        const facepaintColor = (facepaintTransform && facepaintTransform.color) || MASK_FACEPAINT_DEFAULT_COLOR;
        return `<svg class="avatar-real-layer avatar-mask-overlay" viewBox="0 0 550 872" width="100%" height="100%" preserveAspectRatio="xMidYMid meet">
            <g transform="translate(${anchor.tx},${anchor.ty}) scale(${anchor.s})">
                <image href="${MASK_BASE_IMAGE}" x="0" y="0" width="550" height="872"/>
                ${maskOverlayGroup(facepaintSvg, MASK_PIVOT.facepaint, facepaintTransform, facepaintColor)}
                ${maskOverlayGroup(hornSvg, MASK_PIVOT.horn, hornTransform)}
            </g>
        </svg>`;
    }

    /** Höchste besessene Maske-Qualitätsstufe, oder 0 wenn keine Maske vorhanden ist. */
    function bestMaskeQuality(list, kindMap) {
        let best = 0;
        (list || []).forEach(e => {
            const kind = e.type || kindMap[e.equipmentTypeId];
            if (kind === 'maske' && e.qualityLevel > best) best = e.qualityLevel;
        });
        return best;
    }

    const MASK_SLOT_LABEL = { horn: 'Hörner', facepaint: 'Bemalung' };
    // Bewusst "Links/Rechts" und "Oben/Unten" statt "Position X/Y" - ein Koordinatensystem
    // (Achsen, Vorzeichen) ist jungen Spielern nicht zuzumuten, Richtungen sind es.
    const MASK_SLIDER_FIELDS = [
        { field: 'offsetX', label: 'Links · Rechts', min: -150, max: 150, step: 1 },
        { field: 'offsetY', label: 'Oben · Unten', min: -150, max: 150, step: 1 },
        { field: 'rotation', label: 'Drehen', min: -180, max: 180, step: 1 },
        { field: 'scale', label: 'Größe', min: 0.5, max: 2, step: 0.05 },
    ];

    /** Passende gespeicherte Platzierung für slot+variantKey aus einer beliebigen Transform-Liste,
        sonst der eingebaute Standard (0/0/0/1, siehe MASK_PIVOT-Verankerung) - genutzt sowohl für
        die eigene Maske (currentMaskTransform()) als auch beim Ansehen fremder Mitglieder
        (buildMemberAvatarMarkup()), die ihre eigenen gespeicherten Transforms mitbringen. */
    function resolveMaskTransform(transforms, slot, variantKey) {
        if (!variantKey) return null;
        const saved = (transforms || []).find(t => t.slot === slot && t.variantKey === variantKey);
        return saved
            ? { offsetX: saved.offsetX, offsetY: saved.offsetY, rotation: saved.rotation, scale: saved.scale, color: saved.color }
            : { ...MASK_TRANSFORM_DEFAULT };
    }

    /** Aktuell wirksames Transform für einen Slot - noch ungespeicherter Regler-/Farb-Entwurf hat
        Vorrang, sonst resolveMaskTransform() mit den eigenen gespeicherten Platzierungen. */
    function currentMaskTransform(slot) {
        if (maskTransformDraft[slot]) return maskTransformDraft[slot];
        const variantKey = slot === 'horn' ? state.player.maskHornVariant : state.player.maskFacepaintVariant;
        return resolveMaskTransform(state.maskTransforms, slot, variantKey);
    }

    /** Baut NUR das Avatar-Bild (ohne Picker-Panel) neu und setzt es in den zuletzt gerenderten
        Zoom-Wrap - für jeden Regler-Tick, damit die Regler selbst (Fokus/Drag) unangetastet
        bleiben (kein voller render()-Durchlauf, der das ganze Panel neu aufbauen würde). */
    function updateAvatarPreview() {
        if (!avatarRenderParams) return;
        const wrap = el(avatarRenderParams.wrapId);
        if (!wrap) return;
        wrap.innerHTML = buildAvatarMarkup(
            avatarRenderParams.gender, avatarRenderParams.maskeQuality, avatarRenderParams.hasFell,
            state.player.maskHornVariant, state.player.maskFacepaintVariant,
            currentMaskTransform('horn'), currentMaskTransform('facepaint')
        );
    }

    /** Avatar-Bild (in einem zoombaren Wrapper, siehe CSS .avatar-zoom-wrap.editing) + Button/
        Panel des Baukastens - gemeinsam gebaut, weil beide dieselben aktuellen Transforms
        brauchen. `wrapId` unterscheidet Onboarding/Verein-Tab (nur einer von beiden ist je
        Spielerstatus tatsächlich befüllt). */
    function renderAvatarWithPicker(wrapId, gender, maskeQuality, hasFell) {
        avatarRenderParams = { wrapId, gender, maskeQuality, hasFell };
        const avatarHtml = buildAvatarMarkup(
            gender, maskeQuality, hasFell,
            state.player.maskHornVariant, state.player.maskFacepaintVariant,
            currentMaskTransform('horn'), currentMaskTransform('facepaint')
        );
        return `<div class="avatar-zoom-wrap${maskPanelOpen ? ' editing' : ''}" id="${wrapId}">${avatarHtml}</div>${buildMaskPickerMarkup()}`;
    }

    /** Button + auf-/zuklappbares Auswahl-Panel, direkt neben dem Avatar eingebettet (siehe
        renderOnboarding/renderVereinTab) - nur sichtbar, sobald überhaupt eine eigene Maske
        besessen wird (nichts zum Auswählen sonst). Beim Öffnen zoomt die Avatar-Vorschau auf den
        Kopf (siehe .avatar-zoom-wrap.editing), damit beim Feinjustieren nicht der ganze Körper im
        Weg steht. */
    function buildMaskPickerMarkup() {
        if (!state.player || state.player.maskQuality < 1) return '';

        const current = { horn: state.player.maskHornVariant, facepaint: state.player.maskFacepaintVariant };
        const bySlot = { horn: [], facepaint: [] };
        (state.maskVariants || []).forEach(v => {
            if (v.minQualityLevel <= state.player.maskQuality) bySlot[v.slot].push(v);
        });

        const swatchRow = slot => {
            const noneBtn = `<button class="mask-swatch-btn${!current[slot] ? ' selected' : ''}" data-mask-slot="${slot}" data-mask-variant="">Keine</button>`;
            const optionBtns = bySlot[slot].map(v => `
                <button class="mask-swatch-btn${current[slot] === v.variantKey ? ' selected' : ''}" data-mask-slot="${slot}" data-mask-variant="${escapeHtml(v.variantKey)}">${escapeHtml(v.name)}</button>
            `).join('');
            const adjustToggleBtn = current[slot]
                ? `<button class="btn mask-adjust-toggle-btn" data-mask-adjust-toggle="${slot}">${maskTransformExpanded[slot] ? 'Feinjustierung ▲' : 'Feinjustierung ▼'}</button>`
                : '';
            return `<div class="mask-picker-row"><span class="mask-picker-label">${MASK_SLOT_LABEL[slot]}</span>${noneBtn}${optionBtns}${adjustToggleBtn}</div>`;
        };

        const colorRow = slot => {
            if (slot !== 'facepaint') return '';
            const t = currentMaskTransform(slot) || MASK_TRANSFORM_DEFAULT;
            const activeColor = (t.color || MASK_FACEPAINT_DEFAULT_COLOR).toLowerCase();
            const swatches = MASK_FACEPAINT_COLORS.map(c => `
                <button class="mask-color-swatch${activeColor === c.hex.toLowerCase() ? ' selected' : ''}"
                    style="background:${c.hex}" data-mask-color-slot="${slot}" data-mask-color="${c.hex}"
                    aria-label="${escapeHtml(c.name)}" title="${escapeHtml(c.name)}"></button>
            `).join('');
            return `<div class="mask-picker-row"><span class="mask-picker-label">Farbe</span>${swatches}</div>`;
        };

        const transformEditor = slot => {
            if (!current[slot] || !maskTransformExpanded[slot]) return '';
            const t = currentMaskTransform(slot) || MASK_TRANSFORM_DEFAULT;
            const sliders = MASK_SLIDER_FIELDS.map(f => `
                <label class="mask-slider-row">${f.label}
                    <input type="range" min="${f.min}" max="${f.max}" step="${f.step}" value="${t[f.field]}"
                        data-mask-transform-slot="${slot}" data-mask-transform-field="${f.field}">
                    <span class="mask-slider-value" data-mask-transform-readout="${slot}-${f.field}">${t[f.field]}</span>
                </label>
            `).join('');
            return `<div class="mask-transform-editor">
                ${colorRow(slot)}
                ${sliders}
                <div class="btn-row">
                    <button class="btn" data-mask-transform-reset="${slot}">Standard</button>
                    <button class="btn primary" data-mask-transform-save="${slot}">Position speichern</button>
                </div>
            </div>`;
        };

        return `
            <button class="btn mask-picker-toggle-btn" id="mask-picker-toggle-btn">${maskPanelOpen ? 'Maske schließen' : 'Maske gestalten'}</button>
            <div class="mask-picker-panel${maskPanelOpen ? '' : ' hidden'}" id="mask-picker-panel">
                ${swatchRow('horn')}
                ${transformEditor('horn')}
                ${swatchRow('facepaint')}
                ${transformEditor('facepaint')}
            </div>
        `;
    }

    async function handleMaskPickerClicks(evt) {
        if (evt.target.closest('#mask-picker-toggle-btn')) {
            maskPanelOpen = !maskPanelOpen;
            maskTransformDraft = { horn: null, facepaint: null };
            maskTransformExpanded = { horn: false, facepaint: false };
            render();
            return true;
        }

        const adjustToggleBtn = evt.target.closest('[data-mask-adjust-toggle]');
        if (adjustToggleBtn) {
            const slot = adjustToggleBtn.dataset.maskAdjustToggle;
            maskTransformExpanded[slot] = !maskTransformExpanded[slot];
            render();
            return true;
        }

        const swatchBtn = evt.target.closest('[data-mask-slot]');
        if (swatchBtn) {
            const slot = swatchBtn.dataset.maskSlot;
            try {
                await Api.post('/mask/variant', { slot, variantKey: swatchBtn.dataset.maskVariant || null });
                maskTransformDraft[slot] = null;
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
            return true;
        }

        const resetBtn = evt.target.closest('[data-mask-transform-reset]');
        if (resetBtn) {
            maskTransformDraft[resetBtn.dataset.maskTransformReset] = { ...MASK_TRANSFORM_DEFAULT };
            render();
            return true;
        }

        const colorSwatchBtn = evt.target.closest('[data-mask-color-slot]');
        if (colorSwatchBtn) {
            const slot = colorSwatchBtn.dataset.maskColorSlot;
            maskTransformDraft[slot] = { ...(currentMaskTransform(slot) || MASK_TRANSFORM_DEFAULT), color: colorSwatchBtn.dataset.maskColor };
            render();
            return true;
        }

        const saveBtn = evt.target.closest('[data-mask-transform-save]');
        if (saveBtn) {
            const slot = saveBtn.dataset.maskTransformSave;
            const variantKey = slot === 'horn' ? state.player.maskHornVariant : state.player.maskFacepaintVariant;
            const t = currentMaskTransform(slot);
            try {
                await Api.post('/mask/transform', { slot, variantKey, ...t });
                maskTransformDraft[slot] = null;
                showToast('Position gespeichert');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
            return true;
        }

        return false;
    }

    function handleMaskSliderInput(evt) {
        const slider = evt.target.closest('[data-mask-transform-slot]');
        if (!slider) return false;

        const slot = slider.dataset.maskTransformSlot;
        const field = slider.dataset.maskTransformField;
        const value = parseFloat(slider.value);

        maskTransformDraft[slot] = { ...(maskTransformDraft[slot] || currentMaskTransform(slot) || MASK_TRANSFORM_DEFAULT), [field]: value };

        const readout = document.querySelector(`[data-mask-transform-readout="${slot}-${field}"]`);
        if (readout) readout.textContent = value;

        updateAvatarPreview();
        return true;
    }

    function buildAvatarMarkup(gender, maskeQuality, hasFell, hornVariant, facepaintVariant, hornTransform, facepaintTransform) {
        const real = REAL_AVATAR_ASSETS[gender];
        if (real) {
            // "Legacy"-Look (keine Baukasten-Variante gewählt): exakt das bisherige Verhalten -
            // fotografischer Komplett-Kopftausch falls für Gender/Qualität vorhanden, sonst
            // nackter Kopf. Sobald mindestens eine Variante gewählt ist, gilt immer der nackte
            // Kopf + Baukasten-Overlay (auch für Qualität 2/3 und "weiblich", die bisher gar kein
            // Maskenbild hatten).
            const isLegacy = !hornVariant && !facepaintVariant;
            const maskeSrc = isLegacy && real.maske && real.maske[maskeQuality];
            const headLayer = maskeSrc
                ? `<img class="avatar-real-layer" src="${maskeSrc}" alt="">`
                : `<img class="avatar-real-layer" src="${real.head}" alt="">`;
            const overlayLayer = isLegacy ? '' : buildMaskOverlaySvg(gender, hornVariant, facepaintVariant, hornTransform, facepaintTransform);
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
                ${overlayLayer}
            </div>`;
        }

        const base = AVATAR_SVG[gender] || AVATAR_SVG.maennlich;
        const overlay = (hasFell ? AVATAR_OVERLAY_FELL : '') + (maskeQuality ? AVATAR_OVERLAY_MASKE : '');
        return base.replace('</svg>', overlay + '</svg>');
    }

    /** Avatar eines FREMDEN Vereinsmitglieds (reiner Lesezugriff, kein Baukasten/Picker) - nutzt
        dieselbe buildAvatarMarkup() wie der eigene Avatar, nur mit dem Gender/den Varianten/
        Transforms dieses Mitglieds statt state.player/state.maskTransforms. */
    function buildMemberAvatarMarkup(member, clubEquipment, kindMap) {
        const own = (clubEquipment || []).filter(e => e.assignedMemberId === member.id);
        const hornTransform = resolveMaskTransform(member.maskTransforms, 'horn', member.maskHornVariant);
        const facepaintTransform = resolveMaskTransform(member.maskTransforms, 'facepaint', member.maskFacepaintVariant);
        return buildAvatarMarkup(
            member.gender, bestMaskeQuality(own, kindMap), equipmentHasKind(own, 'fell', kindMap),
            member.maskHornVariant, member.maskFacepaintVariant, hornTransform, facepaintTransform
        );
    }

    function typeIdToKindMap() {
        const map = {};
        (state.equipmentCatalog || []).forEach(e => { map[e.equipmentTypeId] = e.kind; });
        return map;
    }

    function equipmentHasKind(list, kind, kindMap) {
        return (list || []).some(e => (e.type || kindMap[e.equipmentTypeId]) === kind);
    }

    // Schellen/Kette/Fackel haben (noch) kein eigenes Avatar-Artwork - kleine Icon-Abzeichen
    // (wiederverwendete Shop-Emoji) sind der erste sichtbare Lohn fürs Anziehen dieser Arten.
    function equipmentBadgeMarkup(list, kindMap) {
        const kinds = ['schellen', 'kette', 'fackel'];
        const present = kinds.filter(k => equipmentHasKind(list, k, kindMap));
        if (present.length === 0) return '';
        return `<div class="avatar-badge-row">${present.map(k => `<span class="avatar-badge" title="${k}">${SHOP_ICON_BY_KIND[k]}</span>`).join('')}</div>`;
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

    // Obmann ODER Kassier - für die Aktionen, die laut Scope auch der Kassier ausführen darf
    // (Bewerbungen, Ausrüstung/Inventar). Siehe GameEngine::lockOwnClubAsAdmin() im Backend.
    function isClubAdmin() {
        return state.role === 'obmann' || (state.membership && state.membership.permission === 'kassier');
    }

    function formatCountdown(epochSeconds) {
        const diff = epochSeconds - Math.floor(Date.now() / 1000);
        if (diff <= 0) return 'fertig';
        const m = Math.floor(diff / 60);
        const s = diff % 60;
        return m > 0 ? `noch ${m}m ${s}s` : `noch ${s}s`;
    }

    function formatSeasonDate(epochSeconds) {
        return new Date(epochSeconds * 1000).toLocaleDateString('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    function seasonSectionMarkup(season, ownClubId) {
        if (!season) return '';

        const finaleText = season.finaleSlotAt
            ? `Finale am ${formatSeasonDate(season.finaleSlotAt)}`
            : 'Termin für das Finale steht noch nicht fest';

        const rows = season.leaderboard.map(r => `
            <div class="season-rank-row${r.clubId === ownClubId ? ' own-club' : ''}">
                <span class="season-rank-position">${r.rank}.</span>
                <span class="season-rank-name">${escapeHtml(r.name)}</span>
                <span class="season-rank-rep">${r.reputation} Ansehen</span>
            </div>
        `).join('');

        const ownRankNote = season.ownRank === null
            ? '<p class="hint">Dein Verein ist noch nicht in der Rangliste - noch kein Sieg in dieser Saison.</p>'
            : '';

        return `
            <div class="panel season-panel">
                <h2>${escapeHtml(season.name)}</h2>
                <div class="row-sub">${finaleText}</div>
                ${rows || '<p class="hint">Noch kein Verein hat in dieser Saison ein Event gewonnen.</p>'}
                ${ownRankNote}
            </div>
        `;
    }

    // Dauerhafte Gesamt-Rangliste (clubs.reputation, Lifetime) - eigene Darstellung neben der
    // laufenden Saison-Top-10 (seasonSectionMarkup), gleiche Zeilenstruktur/Styles.
    function clubRankingSectionMarkup(clubRanking, ownClubId) {
        if (!clubRanking) return '';

        const rows = clubRanking.ranking.map(r => `
            <div class="season-rank-row${r.clubId === ownClubId ? ' own-club' : ''}">
                <span class="season-rank-position">${r.rank}.</span>
                <span class="season-rank-name">${escapeHtml(r.name)}</span>
                <span class="season-rank-rep">${r.reputation} Ansehen</span>
            </div>
        `).join('');

        const ownRankNote = clubRanking.ownRank !== null && clubRanking.ownRank > clubRanking.ranking.length
            ? `<p class="hint">Dein Verein liegt auf Platz ${clubRanking.ownRank}.</p>`
            : '';

        return `
            <div class="panel season-panel">
                <h2>Gesamt-Rangliste</h2>
                <div class="row-sub">Alle Vereine nach Ansehen (gesamte Vereinsgeschichte)</div>
                ${rows || '<p class="hint">Noch keine Vereine mit Ansehen.</p>'}
                ${ownRankNote}
            </div>
        `;
    }

    function questsSectionMarkup(quests) {
        if (!quests || quests.items.length === 0) return '';

        const rows = quests.items.map(q => `
            <div class="quest-row${q.completed ? ' completed' : ''}">
                <span class="quest-check">${q.completed ? '✓' : '○'}</span>
                <span class="quest-label">${escapeHtml(q.label)}</span>
                <span class="quest-progress">${q.progress}/${q.target}</span>
            </div>
        `).join('');

        const streakText = quests.streak > 0
            ? `🔥 ${quests.streak} Tag${quests.streak === 1 ? '' : 'e'} in Folge`
            : 'Schließe alle Tagesquests ab, um eine Serie zu starten';

        return `
            <div class="panel quest-panel">
                <h2>Tagesquests</h2>
                <div class="row-sub quest-streak">${streakText}</div>
                ${rows}
            </div>
        `;
    }

    function lexikonSectionMarkup(lexikon) {
        if (!lexikon || lexikon.length === 0) return '<p class="hint">Noch keine Einträge.</p>';

        return lexikon.map(e => e.unlocked ? `
            <div class="lexikon-entry">
                <div class="lexikon-title">${escapeHtml(e.title)}</div>
                <div class="lexikon-body">${escapeHtml(e.body)}</div>
            </div>
        ` : `
            <div class="lexikon-entry locked">
                <div class="lexikon-title">${escapeHtml(e.title)}</div>
                <div class="lexikon-teaser">🔒 ab ${escapeHtml(e.rankName)} (${e.minReputation} Ansehen)</div>
            </div>
        `).join('');
    }

    function renderLexikonOverlay() {
        el('lexikon-overlay-content').innerHTML = lexikonSectionMarkup(state.lexikon);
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
        if (!el('kleiderschrank-overlay').classList.contains('hidden')) renderKleiderschrankOverlay();
        if (!el('member-view-overlay').classList.contains('hidden')) renderMemberViewOverlay();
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
        renderLexikonOverlay();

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
        if (isClubAdmin() && state.applications && state.applications.length > 0) {
            badge.textContent = state.applications.length;
            badge.classList.remove('hidden');
        } else {
            badge.classList.add('hidden');
        }

        renderVereinTab();
        renderWerkstattTab();
        renderVeranstaltungenTab();
        renderBerichteTab();
    }

    function renderOnboarding() {
        el('onboarding-username').textContent = state.player.username;
        const personal = state.personal;
        const kindMap = typeIdToKindMap();
        const equippedPersonal = (personal.equipment || []).filter(e => e.isEquipped);
        el('avatar-display').innerHTML = renderAvatarWithPicker(
            'avatar-zoom-wrap',
            state.player.gender,
            bestMaskeQuality(equippedPersonal, kindMap),
            equipmentHasKind(equippedPersonal, 'fell', kindMap)
        );
        el('avatar-badges').innerHTML = equipmentBadgeMarkup(equippedPersonal, kindMap);
        const hasGear = personal.hasMaskeAndFell;
        const soloLauf = state.soloLauf || { completed: false, pending: null, open: [] };
        const clubGateReady = hasGear && soloLauf.completed;

        el('onboarding-hint').textContent = !hasGear
            ? 'Sammle Material und kaufe dir zuerst im Shop eine eigene Maske und ein Fell, bevor du ins Vereinsleben einsteigen kannst.'
            : !soloLauf.completed
                ? 'Du hast eine eigene Maske und ein Fell - bestehe jetzt einen Solo-Lauf, bevor du einen Verein gründen oder dich bewerben kannst.'
                : 'Du hast einen Solo-Lauf bestanden - gründe einen Verein oder bewirb dich bei einem bestehenden.';

        el('p-holz').textContent = personal.holz;
        el('p-fell').textContent = personal.fell;
        el('p-metall').textContent = personal.metall;
        el('p-pigment').textContent = personal.pigment;

        el('solo-lauf-panel').classList.toggle('hidden', !hasGear || soloLauf.completed);
        el('club-choice-panel').classList.toggle('hidden', !clubGateReady);
        if (hasGear && !soloLauf.completed) {
            renderSoloLaufPanel(soloLauf);
        }
        el('onboarding-quests').innerHTML = questsSectionMarkup(state.quests);
        renderShop();

        const list = el('club-list');
        list.innerHTML = '';
        (state.clubs || []).forEach(c => {
            const row = document.createElement('div');
            row.className = 'club-list-item';
            row.innerHTML = `
                <div>
                    <div class="name">${escapeHtml(c.name)}</div>
                    <div class="meta">${escapeHtml(c.rankName)} · Level ${c.level} · ${c.memberCount}/${c.memberCap} Mitglieder · Ansehen ${c.reputation}</div>
                </div>
                <button class="btn" data-apply="${c.id}">Bewerben</button>
            `;
            list.appendChild(row);
        });
        if ((state.clubs || []).length === 0) {
            list.innerHTML = '<p class="hint">Noch kein Verein gegründet - sei der Erste.</p>';
        }
    }

    function renderSoloLaufPanel(soloLauf) {
        const list = el('solo-lauf-list');
        if (soloLauf.pending) {
            el('solo-lauf-hint').textContent = 'Angemeldet: wartet auf den Termin.';
            list.innerHTML = `
                <div class="club-list-item">
                    <div>
                        <div class="name">${escapeHtml(soloLauf.pending.name)}</div>
                        <div class="meta">Termin: ${new Date(soloLauf.pending.slotAt * 1000).toLocaleString('de-AT')}</div>
                    </div>
                </div>
            `;
            return;
        }
        el('solo-lauf-hint').textContent = 'Melde dich für einen Solo-Lauf an.';
        list.innerHTML = '';
        (soloLauf.open || []).forEach(s => {
            const row = document.createElement('div');
            row.className = 'club-list-item';
            row.innerHTML = `
                <div>
                    <div class="name">${escapeHtml(s.name)}</div>
                    <div class="meta">Termin: ${new Date(s.slotAt * 1000).toLocaleString('de-AT')} · Frist: ${new Date(s.applicationDeadline * 1000).toLocaleString('de-AT')}</div>
                </div>
                <button class="btn primary" data-apply-solo-lauf="${s.id}">Anmelden</button>
            `;
            list.appendChild(row);
        });
        if ((soloLauf.open || []).length === 0) {
            list.innerHTML = '<p class="hint">Aktuell kein Solo-Lauf offen - bald wieder verfügbar.</p>';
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
        const shopOptions = catalog.filter(e => e.qualityLevel === 1);

        const ownedCountByType = {};
        (personal.equipment || []).forEach(e => {
            ownedCountByType[e.equipmentTypeId] = (ownedCountByType[e.equipmentTypeId] || 0) + 1;
        });

        const items = el('shop-items');
        items.innerHTML = '';
        shopOptions.forEach(opt => {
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
        const avatarMarkup = renderAvatarWithPicker(
            'avatar-zoom-wrap-main',
            state.player.gender,
            bestMaskeQuality(ownEquipment, kindMap),
            equipmentHasKind(ownEquipment, 'fell', kindMap)
        );

        const bannerName = (state.clubBannerCatalog || []).find(b => b.bannerKey === club.bannerKey)?.name || '';

        let html = `
            <div class="panel" style="text-align: center;">
                <div id="avatar-display-main">${avatarMarkup}</div>
                ${equipmentBadgeMarkup(ownEquipment, kindMap)}
                <div class="row-sub">Dein Auftritt als ${state.membership ? roleName(state.membership.role) : '...'}</div>
            </div>
            <div class="panel" style="${club.accentColor ? `border-color:${club.accentColor}` : ''}">
                <h2>${bannerName ? escapeHtml(bannerName) + ' ' : ''}${escapeHtml(club.name)}</h2>
                <div class="row-sub">${escapeHtml(club.rankName)} · Level ${club.level} · Werkstatt Lv. ${club.workshopLevel} ·
                    ${club.members.length}/${club.memberCap} Mitglieder</div>
                ${state.role === 'obmann' ? `
                    <div class="btn-row" style="flex-wrap: wrap; margin-top: 8px;">
                        ${(state.clubBannerCatalog || []).map(b => {
                            const owned = (club.ownedBanners || []).includes(b.bannerKey);
                            return owned
                                ? `<button class="btn ${club.bannerKey === b.bannerKey ? 'primary' : ''}" data-select-banner="${b.bannerKey}">${escapeHtml(b.name)}</button>`
                                : `<button class="btn" data-buy-banner="${b.bannerKey}">${escapeHtml(b.name)} (${b.costCredits}💰)</button>`;
                        }).join('')}
                        ${club.bannerKey ? `<button class="btn" data-select-banner="">Kein Banner</button>` : ''}
                    </div>
                    <div class="row-sub" style="margin-top: 8px;">Vereinsfarbe:
                        <input type="color" id="club-accent-color-input" value="${club.accentColor || '#e2792a'}">
                    </div>
                ` : ''}
            </div>
        `;

        html += questsSectionMarkup(state.quests);
        html += seasonSectionMarkup(state.season, club.id);
        html += clubRankingSectionMarkup(state.clubRanking, club.id);

        if (isClubAdmin() && state.applications && state.applications.length > 0) {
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
        const ownMemberId = state.membership ? state.membership.id : null;
        club.members.forEach(m => {
            const kassierBadge = m.permission === 'kassier' ? '<span class="kassier-badge">Kassier</span>' : '';
            const canToggleKassier = state.role === 'obmann' && m.id !== ownMemberId;
            html += `
                <div class="member-row" data-view-member="${m.id}">
                    <div class="row-main">
                        <span class="row-title">${escapeHtml(m.username)} ${kassierBadge}</span>
                        <span class="row-sub">${roleName(m.role)} · Level ${m.level}</span>
                    </div>
                    ${statusTag(m.status)}
                    ${canToggleKassier ? `
                        <button class="btn" data-set-permission="${m.id}" data-permission="${m.permission === 'kassier' ? 'mitglied' : 'kassier'}">
                            ${m.permission === 'kassier' ? 'Kassier entfernen' : 'Zum Kassier machen'}
                        </button>
                    ` : ''}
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

        if (isClubAdmin()) {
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
                            ${lvl.costCredits > 0 ? `<button class="btn primary" data-buy-credits="${typeId}" data-quality="${lvl.qualityLevel}">Sofort (${lvl.costCredits}💰)</button>` : ''}
                        </div>
                    `;
                });
                html += '</div>';
            });
            html += '</div></div>';
        }

        if (state.role === 'obmann') {
            html += '<div class="panel"><h2>Verbrauchsgegenstände</h2>';
            (state.consumableCatalog || []).forEach(item => {
                const owned = (club.inventory || {})[item.itemKey] || 0;
                html += `
                    <div class="quality-row">
                        <span>${escapeHtml(item.name)} <span class="row-sub">${escapeHtml(item.description)} · Besitz: ${owned}</span></span>
                        <button class="btn primary" data-buy-consumable="${item.itemKey}">Kaufen (${item.costCredits}💰)</button>
                    </div>
                `;
            });
            if ((club.inventory || {}).eilauftrag > 0 && club.workshopQueue.length > 0) {
                html += '<button class="btn primary" id="use-eilauftrag-btn" style="width: 100%; margin-top: 8px;">Eilauftrag einsetzen</button>';
            }
            html += '</div>';
        }

        if (isClubAdmin()) {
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
            let assignControl = assignedMember ? `an ${escapeHtml(assignedMember.username)} vergeben` : 'nicht vergeben';
            if (isClubAdmin()) {
                let options = '<option value="">nicht vergeben</option>';
                club.members.forEach(m => {
                    const sel = m.id === eq.assignedMemberId ? 'selected' : '';
                    options += `<option value="${m.id}" ${sel}>${escapeHtml(m.username)} (${roleName(m.role)}, Lv. ${m.level})</option>`;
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
                            <span class="row-title">${escapeHtml(m.username)}</span>
                            <span class="row-sub">${roleName(m.role)} · Level ${m.level} · Training auf Lv. ${m.level + 1}: ${cost} Kasse</span>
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
            const hasPotion = state.role === 'obmann' && ((state.club || {}).inventory || {}).vorbereitungstrank > 0;
            html += `
                <div class="event-row">
                    <div class="row-main">
                        <span class="row-title">${escapeHtml(ev.name)}</span>
                        <span class="row-sub">min. ${ev.minMembers} Mitglieder, Qualität ab ${qualityName(ev.minEquipmentQuality)} ·
                            Belohnung: ${ev.rewardCredits} Kasse, ${ev.rewardReputation} Ansehen${materialReward ? ', ' + materialReward : ''} ·
                            ${ev.maxWinners} Platz/Plätze</span>
                        ${hasPotion ? `<label class="row-sub"><input type="checkbox" data-use-potion-for="${ev.id}"> Vorbereitungs-Trank einsetzen</label>` : ''}
                    </div>
                    ${state.role === 'obmann' ? `<button class="btn primary" data-apply-event="${ev.id}">Bewerben</button>` : ''}
                </div>
            `;
        });
        html += '</div>';
        el('tab-veranstaltungen').innerHTML = html;
    }

    // --- Berichte/Urkunden ---------------------------------------------------

    let currentBerichtEntry = null;

    function berichtIcon(entry) {
        if (entry.kind === 'club_event') return entry.outcome === 'won' ? '🏆' : '📜';
        if (entry.kind === 'season') return entry.rankPosition <= 3 ? '🏆' : '📜';
        return entry.status === 'completed' ? '🔥' : '🌑';
    }

    function berichtDate(entry) {
        return new Date(entry.resolvedAt * 1000).toLocaleDateString('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    function berichtStatsLine(entry) {
        const parts = [];
        if (entry.kind === 'club_event') {
            if (entry.rewardCredits) parts.push(`${entry.rewardCredits} Kasse`);
            if (entry.rewardReputation) parts.push(`${entry.rewardReputation} Ansehen`);
        }
        if (entry.kind === 'season') {
            if (entry.bonusCredits) parts.push(`${entry.bonusCredits} Kasse`);
            if (entry.bonusReputation) parts.push(`${entry.bonusReputation} Ansehen`);
        }
        ['Holz', 'Fell', 'Metall', 'Pigment'].forEach(mat => {
            const v = entry['reward' + mat];
            if (v) parts.push(`${v} ${mat}`);
        });
        return parts.join(' · ') || 'Keine Belohnung';
    }

    async function fetchBerichte() {
        try {
            const data = await Api.get('/berichte');
            state.berichte = data.berichte || [];
        } catch (e) {
            showToast(e.message || 'Berichte konnten nicht geladen werden');
            state.berichte = [];
        }
    }

    function berichteListMarkup(entries) {
        if (!entries || entries.length === 0) return '<p class="hint">Noch keine Berichte vorhanden.</p>';

        return entries.map(e => `
            <div class="bericht-row outcome-${e.outcome || e.status || ''}" data-bericht-open="${e.kind}:${e.id}">
                <span class="bericht-row-icon">${berichtIcon(e)}</span>
                <div class="bericht-row-main">
                    <span class="bericht-row-title">${escapeHtml(e.title)}</span>
                    <span class="bericht-row-date">${berichtDate(e)}</span>
                </div>
            </div>
        `).join('');
    }

    function renderBerichteTab() {
        el('tab-berichte').innerHTML = `<div class="panel"><h2>Berichte</h2>${berichteListMarkup(state.berichte)}</div>`;
    }

    function renderBerichtOverlay(entry) {
        currentBerichtEntry = entry;
        el('bericht-overlay-content').innerHTML = `
            <div class="urkunde-card" id="urkunde-export-target">
                <div class="urkunde-ornament urkunde-ornament-tl">❖</div>
                <div class="urkunde-ornament urkunde-ornament-tr">❖</div>
                <div class="urkunde-kind-icon">${berichtIcon(entry)}</div>
                <h3 class="urkunde-title">${escapeHtml(entry.title)}</h3>
                <p class="urkunde-narrative">${escapeHtml(entry.narrative)}</p>
                <div class="urkunde-stats">${escapeHtml(berichtStatsLine(entry))}</div>
                <div class="urkunde-date">${berichtDate(entry)}</div>
                <div class="urkunde-ornament urkunde-ornament-bl">❖</div>
                <div class="urkunde-ornament urkunde-ornament-br">❖</div>
            </div>
            <div class="bericht-actions">
                <button class="btn" id="bericht-export-btn">📥 Export</button>
                <button class="btn primary" id="bericht-share-btn">📤 Teilen</button>
            </div>
        `;
        el('bericht-overlay').classList.remove('hidden');
    }

    // --- Kleiderschrank ---------------------------------------------------------------------

    function renderKleiderschrankOverlay() {
        const kindMap = typeIdToKindMap();
        const nameByTypeId = {};
        (state.equipmentCatalog || []).forEach(e => { nameByTypeId[e.equipmentTypeId] = e.name; });

        let html;
        if (state.role === null) {
            // Solo: eigene player_equipment-Zeilen, gruppiert nach Art, An-/Ausziehen-Schalter je Zeile.
            const byKind = {};
            (state.personal.equipment || []).forEach(e => {
                (byKind[e.type] = byKind[e.type] || []).push(e);
            });
            html = Object.entries(byKind).map(([kind, items]) => `
                <div class="panel">
                    <h3>${SHOP_ICON_BY_KIND[kind] || '📦'} ${escapeHtml(items[0].name)}</h3>
                    ${items.map(e => `
                        <div class="equipment-row">
                            <div class="row-main">
                                <span class="row-title">${qualityName(e.qualityLevel)}${e.isEquipped ? ' · angezogen' : ''}</span>
                            </div>
                            <button class="btn ${e.isEquipped ? 'danger' : 'primary'}" data-toggle-personal-equip="${e.id}" data-equip="${e.isEquipped ? '0' : '1'}">
                                ${e.isEquipped ? 'Ausziehen' : 'Anziehen'}
                            </button>
                        </div>
                    `).join('')}
                </div>
            `).join('') || '<p class="hint">Noch keine eigene Ausrüstung gebastelt.</p>';
        } else {
            // Verein: volle club.equipment-Liste, Selbstbedienung für unzugewiesen/eigenes, Obmann-Select zusätzlich.
            const club = state.club;
            const myMemberId = state.membership ? state.membership.id : null;
            html = '<div class="panel"><h2>Vereins-Ausrüstung</h2>';
            if ((club.equipment || []).length === 0) {
                html += '<p class="hint">Noch keine Ausrüstung hergestellt.</p>';
            }
            club.equipment.forEach(eq => {
                const assignedMember = club.members.find(m => m.id === eq.assignedMemberId);
                const isMine = eq.assignedMemberId === myMemberId;
                const isFree = eq.assignedMemberId === null;
                let control = assignedMember ? `an ${escapeHtml(assignedMember.username)} vergeben` : 'nicht vergeben';
                if (isClubAdmin()) {
                    let options = '<option value="">nicht vergeben</option>';
                    club.members.forEach(m => {
                        const sel = m.id === eq.assignedMemberId ? 'selected' : '';
                        options += `<option value="${m.id}" ${sel}>${escapeHtml(m.username)} (${roleName(m.role)}, Lv. ${m.level})</option>`;
                    });
                    control = `<select data-assign-equipment="${eq.id}">${options}</select>`;
                } else if (isFree) {
                    control = `<button class="btn primary" data-assign-equipment-self="${eq.id}" data-member="${myMemberId}">Anziehen</button>`;
                } else if (isMine) {
                    control = `<button class="btn danger" data-assign-equipment-self="${eq.id}" data-member="">Ausziehen</button>`;
                }
                html += `
                    <div class="equipment-row">
                        <div class="row-main">
                            <span class="row-title">${escapeHtml(nameByTypeId[eq.equipmentTypeId] || '?')} (${qualityName(eq.qualityLevel)})</span>
                            <span class="row-sub">Zustand ${eq.conditionPercent}%</span>
                        </div>
                        ${control}
                    </div>
                `;
            });
            html += '</div>';
        }
        el('kleiderschrank-overlay-content').innerHTML = html;
    }

    // --- Mitglied ansehen --------------------------------------------------------------------

    function renderMemberViewOverlay() {
        const club = state.club;
        const member = club && (club.members || []).find(m => m.id === viewingMemberId);
        if (!member) return;

        const kindMap = typeIdToKindMap();
        const memberEquipment = (club.equipment || []).filter(e => e.assignedMemberId === member.id);
        const avatarMarkup = buildMemberAvatarMarkup(member, club.equipment, kindMap);

        el('member-view-overlay-content').innerHTML = `
            <div class="panel" style="text-align: center;">
                <div>${avatarMarkup}</div>
                ${equipmentBadgeMarkup(memberEquipment, kindMap)}
                <h2>${escapeHtml(member.username)} ${member.permission === 'kassier' ? '<span class="kassier-badge">Kassier</span>' : ''}</h2>
                <div class="row-sub">${roleName(member.role)} · Level ${member.level}</div>
                ${statusTag(member.status)}
            </div>
        `;
    }

    async function renderCertificateToBlob() {
        const node = el('urkunde-export-target');
        const canvas = await html2canvas(node, { backgroundColor: '#221a12', scale: 2 });
        return new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
    }

    function downloadBlob(blob, filename) {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    }

    async function exportCertificate() {
        const blob = await renderCertificateToBlob();
        downloadBlob(blob, `urkunde-${currentBerichtEntry.kind}-${currentBerichtEntry.id}.png`);
    }

    async function shareCertificate() {
        const blob = await renderCertificateToBlob();
        const file = new File([blob], `urkunde-${currentBerichtEntry.kind}-${currentBerichtEntry.id}.png`, { type: 'image/png' });

        if (navigator.canShare && navigator.canShare({ files: [file] })) {
            try {
                await navigator.share({ files: [file], title: 'Perchten-Urkunde' });
                return;
            } catch (e) {
                if (e.name === 'AbortError') return;
            }
        }
        downloadBlob(blob, `urkunde-${currentBerichtEntry.kind}-${currentBerichtEntry.id}.png`);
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

        if (tab === 'berichte') {
            fetchBerichte().then(renderBerichteTab);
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
        if (await handleMaskPickerClicks(evt)) return;

        const soloBtn = evt.target.closest('[data-apply-solo-lauf]');
        if (soloBtn) {
            try {
                await Api.post('/solo-lauf/apply', { soloEventId: parseInt(soloBtn.dataset.applySoloLauf, 10) });
                el('solo-lauf-error').textContent = '';
                await refresh();
            } catch (e) {
                el('solo-lauf-error').textContent = e.message || 'Anmeldung fehlgeschlagen';
            }
            return;
        }

        if (evt.target.closest('#shop-open-btn')) {
            showShop();
        }
    });

    el('onboarding-screen').addEventListener('input', handleMaskSliderInput);
    document.getElementById('tab-content').addEventListener('input', handleMaskSliderInput);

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

        if (await handleMaskPickerClicks(evt)) return;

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

        const buyCreditsBtn = evt.target.closest('[data-buy-credits]');
        if (buyCreditsBtn) {
            try {
                await Api.post('/workshop/buy-credits', {
                    equipmentTypeId: parseInt(buyCreditsBtn.dataset.buyCredits, 10),
                    qualityLevel: parseInt(buyCreditsBtn.dataset.quality, 10),
                });
                showToast('Sofort gekauft!');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Nicht genug Kasse');
            }
            return;
        }

        const buyConsumableBtn = evt.target.closest('[data-buy-consumable]');
        if (buyConsumableBtn) {
            try {
                await Api.post('/club/consumables/buy', { itemKey: buyConsumableBtn.dataset.buyConsumable });
                showToast('Gekauft!');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Nicht genug Kasse');
            }
            return;
        }

        if (evt.target.closest('#use-eilauftrag-btn')) {
            try {
                await Api.post('/club/consumables/eilauftrag', {});
                showToast('Auftrag sofort fertiggestellt!');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
            return;
        }

        const buyBannerBtn = evt.target.closest('[data-buy-banner]');
        if (buyBannerBtn) {
            try {
                await Api.post('/club/banner/buy', { bannerKey: buyBannerBtn.dataset.buyBanner });
                showToast('Banner gekauft!');
                await refresh();
            } catch (e) {
                showToast(e.message || 'Nicht genug Kasse');
            }
            return;
        }

        const selectBannerBtn = evt.target.closest('[data-select-banner]');
        if (selectBannerBtn) {
            try {
                const key = selectBannerBtn.dataset.selectBanner;
                await Api.post('/club/banner/select', { bannerKey: key === '' ? null : key });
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
            const potionCheckbox = document.querySelector(`[data-use-potion-for="${applyEventBtn.dataset.applyEvent}"]`);
            try {
                await Api.post('/events/apply', {
                    eventId: parseInt(applyEventBtn.dataset.applyEvent, 10),
                    usePreparationBoost: potionCheckbox ? potionCheckbox.checked : false,
                });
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

    // Auf document-Ebene (nicht nur #tab-content) gebunden, damit dieselbe Zuweisungs-<select>
    // auch innerhalb des Kleiderschrank-Overlays funktioniert (liegt außerhalb von #tab-content).
    document.addEventListener('change', async (evt) => {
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
            return;
        }

        if (evt.target.id === 'club-accent-color-input') {
            try {
                await Api.post('/club/accent-color', { color: evt.target.value });
                await refresh();
            } catch (e) {
                showToast(e.message || 'Ungültige Farbe');
            }
        }
    });

    el('announcement-banner').addEventListener('click', (evt) => {
        if (!evt.target.closest('#announcement-dismiss-btn')) return;
        const latest = (state.announcements || [])[0];
        if (latest) dismissAnnouncement(latest.id);
        el('announcement-banner').classList.add('hidden');
    });

    // --- Lexikon - von überall per Header-Link erreichbar (siehe lexikon-overlay in index.html) -
    // Berichte/Urkunden hängen im selben delegierten Listener (gleiches closest()-Muster).
    document.addEventListener('click', async (evt) => {
        if (evt.target.closest('#main-lexikon-open-btn') || evt.target.closest('#onboarding-lexikon-open-btn')) {
            renderLexikonOverlay();
            el('lexikon-overlay').classList.remove('hidden');
            return;
        }
        if (evt.target.closest('#lexikon-close-btn') || evt.target === el('lexikon-overlay')) {
            el('lexikon-overlay').classList.add('hidden');
            return;
        }

        if (evt.target.closest('#onboarding-bericht-open-btn')) {
            await fetchBerichte();
            el('bericht-overlay-content').innerHTML = `<div class="panel"><h2>Deine Berichte</h2>${berichteListMarkup(state.berichte)}</div>`;
            el('bericht-overlay').classList.remove('hidden');
            return;
        }
        const berichtRow = evt.target.closest('[data-bericht-open]');
        if (berichtRow) {
            const [kind, id] = berichtRow.dataset.berichtOpen.split(':');
            const entry = (state.berichte || []).find(e => e.kind === kind && String(e.id) === id);
            if (entry) renderBerichtOverlay(entry);
            return;
        }
        if (evt.target.closest('#bericht-close-btn') || evt.target === el('bericht-overlay')) {
            el('bericht-overlay').classList.add('hidden');
            return;
        }
        if (evt.target.closest('#bericht-export-btn')) {
            try { await exportCertificate(); } catch (e) { showToast('Export fehlgeschlagen'); }
            return;
        }
        if (evt.target.closest('#bericht-share-btn')) {
            try { await shareCertificate(); } catch (e) { showToast('Teilen fehlgeschlagen'); }
            return;
        }

        if (evt.target.closest('#main-kleiderschrank-open-btn') || evt.target.closest('#onboarding-kleiderschrank-open-btn')) {
            renderKleiderschrankOverlay();
            el('kleiderschrank-overlay').classList.remove('hidden');
            return;
        }
        if (evt.target.closest('#kleiderschrank-close-btn') || evt.target === el('kleiderschrank-overlay')) {
            el('kleiderschrank-overlay').classList.add('hidden');
            return;
        }

        const permissionBtn = evt.target.closest('[data-set-permission]');
        if (permissionBtn) {
            try {
                await Api.post('/club/member-permission', {
                    memberId: parseInt(permissionBtn.dataset.setPermission, 10),
                    permission: permissionBtn.dataset.permission,
                });
                await refresh();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
            return;
        }

        const viewMemberRow = evt.target.closest('[data-view-member]');
        if (viewMemberRow) {
            viewingMemberId = parseInt(viewMemberRow.dataset.viewMember, 10);
            renderMemberViewOverlay();
            el('member-view-overlay').classList.remove('hidden');
            return;
        }
        if (evt.target.closest('#member-view-close-btn') || evt.target === el('member-view-overlay')) {
            el('member-view-overlay').classList.add('hidden');
            viewingMemberId = null;
            return;
        }

        const togglePersonal = evt.target.closest('[data-toggle-personal-equip]');
        if (togglePersonal) {
            const equip = togglePersonal.dataset.equip === '1';
            try {
                await Api.post(`/personal/equipment/${equip ? 'equip' : 'unequip'}`, {
                    playerEquipmentId: parseInt(togglePersonal.dataset.togglePersonalEquip, 10),
                });
                await refresh();
                renderKleiderschrankOverlay();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
            return;
        }
        const selfAssign = evt.target.closest('[data-assign-equipment-self]');
        if (selfAssign) {
            try {
                await Api.post('/equipment/assign', {
                    equipmentId: parseInt(selfAssign.dataset.assignEquipmentSelf, 10),
                    memberId: selfAssign.dataset.member ? parseInt(selfAssign.dataset.member, 10) : null,
                });
                await refresh();
                renderKleiderschrankOverlay();
            } catch (e) {
                showToast(e.message || 'Fehler');
            }
        }
    });

    // --- Versions-Badge ---------------------------------------------------------
    // Wird nur vom Deploy-Workflow erzeugt (siehe .github/workflows/deploy.yml) und zeigt
    // Commit-Kurzhash + Deploy-Zeitpunkt, damit nach einem Deploy auf einen Blick erkennbar ist,
    // ob der Browser schon die neue Version lädt (statt eine alte, gecachte).
    fetch('version.json', { cache: 'no-store' })
        .then(res => res.ok ? res.json() : null)
        .then(info => {
            if (!info) return;
            const d = new Date(info.builtAt);
            const stamp = isNaN(d) ? '' : d.toLocaleString('de-AT', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
            el('version-badge').textContent = `v${info.commit} · ${stamp}`;
        })
        .catch(() => {});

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
