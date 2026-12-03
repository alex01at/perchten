// ============================================================================================
// ALPHA-ONLY APK-UPDATE-HINWEIS - NICHT Play-Store-konform (Google erlaubt kein In-App-Update
// an einer eigenen APK vorbei). Nur für die jetzige Sideload-Alpha-Phase gedacht.
//
// VOR PLAY-STORE-RELEASE ENTFERNEN (siehe auch docs/ANDROID.md):
//   1. Diese Datei + www/js/app-version.js löschen.
//   2. Die beiden <script>-Tags + das #update-banner-Markup aus www/index.html entfernen.
//   3. Den ".update-banner"-CSS-Block aus www/css/main.css entfernen.
//   4. Den update-info.json-Exclude-Eintrag aus .github/workflows/deploy.yml entfernen.
//   5. update-info.json + die .apk-Datei vom Produktiv-Server löschen (FTP).
// ============================================================================================
(() => {
    // Läuft NUR innerhalb der nativen Android-App - im normalen Browser (PWA/Dev) passiert
    // nichts, da dort kein Sideload-Update-Mechanismus existiert/erlaubt ist.
    if (!window.Capacitor || !window.Capacitor.isNativePlatform || !window.Capacitor.isNativePlatform()) {
        return;
    }

    const DISMISSED_KEY = 'pt_update_dismissed_version';

    function siteRoot() {
        const apiBase = (window.PERCHTEN_CONFIG && window.PERCHTEN_CONFIG.API_BASE_URL) || '';
        return apiBase.replace(/\/api\/?$/, '/');
    }

    function showBanner(info) {
        const banner = document.getElementById('update-banner');
        if (!banner) return;
        banner.innerHTML = `
            <span>Update verfügbar${info.versionName ? ' (v' + info.versionName + ')' : ''} · </span>
            <a href="${info.apkUrl}" target="_blank" rel="noopener">Jetzt laden</a>
            <button type="button" id="update-banner-dismiss-btn" aria-label="Schließen">✕</button>
        `;
        banner.classList.remove('hidden');
        document.getElementById('update-banner-dismiss-btn').addEventListener('click', () => {
            localStorage.setItem(DISMISSED_KEY, String(info.versionCode));
            banner.classList.add('hidden');
        });
    }

    async function checkForUpdate() {
        try {
            const res = await fetch(siteRoot() + 'update-info.json', { cache: 'no-store' });
            if (!res.ok) return;
            const info = await res.json();

            const installedCode = window.PERCHTEN_APP_VERSION_CODE || 0;
            if (!(info.versionCode > installedCode)) return;

            const dismissed = parseInt(localStorage.getItem(DISMISSED_KEY) || '0', 10);
            if (info.versionCode <= dismissed) return;

            showBanner(info);
        } catch (e) {
            // Kein update-info.json auf dem Server, oder offline - einfach nichts anzeigen.
        }
    }

    checkForUpdate();
})();
