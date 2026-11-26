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
