# Android / Capacitor

Capacitor-Grundgerüst (Phase 4). App-ID `com.perchten.app`, Name "Perchten" - nach
Veröffentlichung praktisch permanent, bewusst entschieden (2026-11-26).

## Voraussetzungen für diese Dev-Umgebung

Node.js/npm und ein JDK waren hier ursprünglich nicht installiert (anders als das Android SDK
unter `~/Android/Sdk`, das schon vorhanden war). Nachinstalliert per:

```
sudo apt install -y openjdk-17-jdk nodejs npm
```

## Test-APK bauen

```
cd /home/alex/perchten
npm install                      # einmalig
npx cap sync android             # kopiert www/ ins Android-Projekt
cd android
export ANDROID_HOME=$HOME/Android/Sdk
export JAVA_HOME=/usr/lib/jvm/java-17-openjdk-amd64
./gradlew assembleDebug
```

APK liegt danach unter `android/app/build/outputs/apk/debug/app-debug.apk`.

**Für den APK-Update-Hinweis (siehe Abschnitt weiter unten) vor dem Build zusätzlich:**
`android/app/build.gradle`s `versionCode` hochzählen UND denselben Wert in
`www/js/app-version.js` (`PERCHTEN_APP_VERSION_CODE`) eintragen - sonst erkennt die neue APK
sich selbst fälschlich als "veraltet" bzw. zeigt das Update-Banner gar nicht erst an.

## Wichtigster Stolperstein: API-Adresse

Capacitor bündelt `www/` direkt in die APK - die App läuft NICHT im Browser dieses Rechners,
sondern eigenständig auf dem Handy. `window.PERCHTEN_CONFIG.API_BASE_URL` in `www/config.js`
darf deshalb NICHT auf `127.0.0.1` zeigen (das wäre vom Handy aus das Handy selbst), sondern auf
die tatsächliche LAN-IP des Entwicklungsrechners (aktuell `192.168.1.114`, per `hostname -I`
ermittelt - ändert sich, wenn sich der Rechner neu ins Netz einbucht oder einen anderen Router
nutzt, dann hier + in `config.js` nachziehen und `npx cap sync android` + Rebuild).

Voraussetzung: Handy und Entwicklungsrechner im selben WLAN, UND der API-Dev-Server muss auf
`0.0.0.0` lauschen, nicht nur `127.0.0.1`:

```
PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:8097 -t api/public api/public/index.php
```

(Der statische www-Server auf 8079 wird vom Handy aus NICHT gebraucht, da die Assets in der
APK stecken - nur der API-Server muss von außen erreichbar sein.)

`capacitor.config.json` setzt `android.allowMixedContent` und `server.cleartext` auf `true`,
damit die (nur über `http://`, nicht `https://` laufende) Dev-API überhaupt angesprochen werden
darf - für einen späteren Produktivbetrieb mit echtem Server gehört das durch ein echtes
HTTPS-Zertifikat ersetzt, nicht so veröffentlicht.

## Installation auf einem echten Gerät

"Unbekannte Quellen"/"App-Installation aus dieser Quelle zulassen" muss auf dem Handy aktiviert
sein (Einstellungen → Sicherheit, Formulierung je nach Android-Version unterschiedlich). APK
z.B. per USB-Kabel, Cloud-Link oder `adb install app-debug.apk` übertragen.

## Unverifiziert

Kein Gerät/Emulator in dieser Dev-Umgebung angeschlossen - der Build läuft durch, aber ob die
App auf einem echten Handy tatsächlich startet und die API erreicht, ist noch nicht getestet.

## APK-Update-Hinweis (ALPHA-ONLY, nicht Play-Store-konform)

Da die APK `www/` zum Build-Zeitpunkt fest einbündelt (kein `server.url` in
`capacitor.config.json`), braucht JEDE Frontend-Änderung eine neue APK. `www/js/update-check.js`
zeigt deshalb innerhalb der App (nicht im Browser) ein kleines Banner, sobald eine neuere Version
verfügbar ist, mit einem Link zur `.apk`-Datei - Android übernimmt Download + Installationsdialog
selbst, genau wie beim jetzigen manuellen Sideloaden.

**Bei jeder neuen Test-APK:**
1. `versionCode` in `android/app/build.gradle` UND `PERCHTEN_APP_VERSION_CODE` in
   `www/js/app-version.js` um 1 erhöhen, dann wie oben beschrieben bauen.
2. Die neue `.apk`-Datei per FTP auf den Server hochladen (z.B. als
   `perchten-latest.apk` im Dokumentenstamm der Subdomain).
3. `update-info.json` (Vorlage: `www/update-info.json.example`) auf dem Server anlegen/
   aktualisieren - `versionCode` muss zum neuen Build passen, `apkUrl` auf die hochgeladene Datei
   zeigen. Wird NIE automatisch deployt (siehe Exclude in `.github/workflows/deploy.yml`), nur
   von Hand per FTP gepflegt - gleiche Behandlung wie `api/config/config.php`.

### Vor einer echten Play-Store-Veröffentlichung entfernen

Google erlaubt keine In-App-Update-Mechanismen an einer eigenen APK vorbei - dieser Hinweis ist
bewusst komplett isoliert gehalten, damit er sich vor einem Play-Store-Release leicht wieder
entfernen lässt:

1. `www/js/app-version.js` und `www/js/update-check.js` löschen.
2. Die beiden zugehörigen `<script>`-Tags + das `#update-banner`-Markup aus `www/index.html`
   entfernen.
3. Den `#update-banner`-CSS-Block aus `www/css/main.css` entfernen.
4. Den `update-info.json`-Exclude-Eintrag aus `.github/workflows/deploy.yml` wieder entfernen.
5. `update-info.json` + die `.apk`-Datei vom Produktiv-Server löschen (FTP).
