// Hintergrundmusik - komplett eigenständig, unabhängig vom app.js-Render-Zyklus (Lautstärke/
// Stumm sind eine reine Geräte-Einstellung, kein Server-Zustand, daher auch kein state()-Feld
// nötig). Button + Panel sind statisches Markup in index.html, nicht Teil irgendeines Tabs.
(() => {
    const VOLUME_KEY = 'pt_music_volume';
    const MUTED_KEY = 'pt_music_muted';
    const DEFAULT_VOLUME = 0.4;

    const audio = document.getElementById('bg-music');
    const toggleBtn = document.getElementById('music-toggle-btn');
    const panel = document.getElementById('music-panel');
    const muteCheckbox = document.getElementById('music-mute-checkbox');
    const volumeSlider = document.getElementById('music-volume-slider');

    function loadVolume() {
        const stored = parseFloat(localStorage.getItem(VOLUME_KEY));
        return isNaN(stored) ? DEFAULT_VOLUME : Math.min(1, Math.max(0, stored));
    }
    function loadMuted() {
        return localStorage.getItem(MUTED_KEY) === '1';
    }

    let volume = loadVolume();
    let muted = loadMuted();

    function applyToAudio() {
        audio.volume = muted ? 0 : volume;
    }
    function applyToControls() {
        muteCheckbox.checked = muted;
        volumeSlider.value = String(Math.round(volume * 100));
    }

    applyToAudio();
    applyToControls();

    // Browser verbieten Audio-Autoplay ohne Nutzer-Geste - startet deshalb erst beim ersten
    // Antippen/Klick irgendwo in der App, läuft danach durchgehend weiter (auch bei
    // Lautstärke 0/stumm, damit "Entstummen" später ohne erneute Geste sofort hörbar ist).
    const startOnFirstGesture = () => {
        audio.play().catch(() => {});
    };
    ['click', 'touchstart', 'keydown'].forEach(evt => {
        document.addEventListener(evt, startOnFirstGesture, { once: true, capture: true });
    });

    toggleBtn.addEventListener('click', () => {
        panel.classList.toggle('hidden');
    });
    document.addEventListener('click', (evt) => {
        if (!panel.classList.contains('hidden') && !evt.target.closest('#music-panel') && !evt.target.closest('#music-toggle-btn')) {
            panel.classList.add('hidden');
        }
    });

    muteCheckbox.addEventListener('change', () => {
        muted = muteCheckbox.checked;
        localStorage.setItem(MUTED_KEY, muted ? '1' : '0');
        applyToAudio();
    });
    volumeSlider.addEventListener('input', () => {
        volume = parseInt(volumeSlider.value, 10) / 100;
        localStorage.setItem(VOLUME_KEY, String(volume));
        if (muted && volume > 0) {
            muted = false;
            localStorage.setItem(MUTED_KEY, '0');
            muteCheckbox.checked = false;
        }
        applyToAudio();
    });
})();
