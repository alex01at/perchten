# Produktiv-Deploy (perchten.internetprofis.at)

Der Server hat **kein SSH**, nur FTP(S) + ein Hosting-Control-Panel (vermutlich mit phpMyAdmin).
Deploy läuft deshalb über eine GitHub-Actions-Pipeline (FTPS-Upload), analog zum bestehenden
Workflow bei findmichonline. Alles, was einmalig manuell über das Control-Panel/phpMyAdmin/FTP
erledigt werden muss, steht hier einzeln markiert.

## 1. Einmalig: Subdomain + SSL (Control-Panel deines Hosters)

- Subdomain `perchten.internetprofis.at` anlegen, Dokumentenstamm auf einen neuen, leeren
  Ordner zeigen lassen (z.B. `perchten/` im Webspace - der genaue Pfad landet gleich im
  GitHub-Secret `FTP_SERVER_DIR`).
- Kostenloses SSL (Let's Encrypt/AutoSSL) für diese Subdomain aktivieren. Ohne SSL funktioniert
  die Android-App später nicht (braucht `https://`, siehe `docs/ANDROID.md`).

## 2. Einmalig: Datenbank anlegen (Control-Panel deines Hosters)

- Neue MySQL/MariaDB-Datenbank + eigenen DB-User anlegen (Name frei wählbar, z.B. `perchten`).
- Host ist bei den meisten Shared-Hostern **`localhost`** aus PHP-Sicht, nicht die lokale
  Dev-Adresse aus diesem Repo.
- Die drei Werte (DB-Name, DB-User, DB-Passwort) notieren - werden gleich in `config.php`
  gebraucht (NICHT als GitHub-Secret, die Datei bleibt bewusst nur auf dem Server, siehe unten).

## 3. Einmalig: Schema importieren (phpMyAdmin)

Kein SSH → `api/bin/migrate.php` kann auf dem Server nicht laufen. Stattdessen:

1. phpMyAdmin öffnen, die in Schritt 2 angelegte Datenbank auswählen.
2. Tab **Importieren**, Datei `docs/production_schema_combined.sql` aus diesem Repo hochladen
   (enthält alle 9 Migrationen in der richtigen Reihenfolge + Katalogdaten + Spielbalance-Werte,
   bereits lokal gegen eine frische Datenbank getestet).
3. Fertig - danach existieren alle Tabellen inkl. `equipment_levels`/`game_config` mit den
   Standardwerten (über das Admin-Panel später anpassbar).

Falls später doch noch SSH dazukommt: die Datei markiert alle 9 Migrationen zusätzlich in
`schema_migrations` als bereits angewendet, `migrate.php` würde sie also nicht erneut versuchen.

## 4. Einmalig: Produktiv-`config.php` von Hand hochladen (FTP-Client, z.B. FileZilla)

**Diese Datei wird NIE automatisch deployt** (siehe `.github/workflows/deploy.yml` - schließt
`api/config/config.php` bewusst aus, damit echte Zugangsdaten nie im Git-Repo landen und nie
versehentlich überschrieben werden).

1. `api/config/config.production.php.example` aus diesem Repo als Vorlage nehmen.
2. Lokal eine Kopie ausfüllen: DB-Zugangsdaten aus Schritt 2, `game_speed` auf `1` (NICHT den
   Dev-Wert 20 übernehmen - der beschleunigt Werkstatt-/Trainingszeiten absichtlich für Tests),
   ein neues zufälliges `token_secret`, ein eigenes sicheres `admin_password` (NICHT den
   Dev-Standardwert `perchten-admin-local`).
3. Diese ausgefüllte Datei per FTP-Client als `api/config/config.php` auf den Server hochladen
   (in den gleichen Ordner, in den später auch die Pipeline deployt - landet dort VOR dem
   ersten automatischen Deploy, damit der direkt funktioniert).

## 5. Einmalig: GitHub-Secrets hinterlegen

Im GitHub-Repo unter **Settings → Secrets and variables → Actions → New repository secret**,
vier Secrets (Werte stehen in den FTP-Zugangsdaten deines Hosters, NICHT hier im Chat/Repo
teilen):

| Secret-Name      | Wert                                                                                           |
| ---------------- | ---------------------------------------------------------------------------------------------- |
| `FTP_SERVER`     | FTP(S)-Hostname deines Hosters (z.B. `ftp.internetprofis.at`)                                  |
| `FTP_USERNAME`   | dein FTP-Benutzername                                                                          |
| `FTP_PASSWORD`   | dein FTP-Passwort                                                                              |
| `FTP_SERVER_DIR` | Zielordner auf dem Server (der Dokumentenstamm der Subdomain aus Schritt 1, z.B. `/perchten/`) |

## 6. Deploy auslösen

GitHub → Reponame → Tab **Actions** → Workflow "Deploy nach perchten.internetprofis.at" →
**Run workflow**. Läuft NICHT automatisch bei jedem Push (bewusste Entscheidung, siehe
Kommentar in `deploy.yml`) - erst nach diesem manuellen Klick.

Der Workflow lädt `api/` (ohne `config.php`) und `www/` (mit `config.js` durch die
Produktiv-Variante `config.production.js` ersetzt, zeigt auf
`https://perchten.internetprofis.at/api`) per FTPS hoch.

## 7. Nach dem ersten Deploy prüfen

- `https://perchten.internetprofis.at/` öffnet die Registrierung.
- Testregistrierung durchführen, einmal play-testen.
- `https://perchten.internetprofis.at/admin.html` öffnet das Admin-Panel, Login mit dem in
  Schritt 4 gesetzten `admin_password` (NICHT dem Dev-Standardwert).
- Falls 404/500: vermutlich fehlt `mod_rewrite` oder `.htaccess`-Unterstützung ist im
  Control-Panel deaktiviert - beim Hoster-Support nachfragen, ob `AllowOverride All` (oder
  gleichwertig) für diesen Ordner aktiv ist.

## 8. Android-APK gegen die Produktiv-API bauen

Die APK bündelt `www/` direkt hinein (siehe `docs/ANDROID.md`) - für eine Produktiv-APK muss
`www/config.js` VOR `npx cap sync android` vorübergehend auf die Produktiv-URL zeigen:

```
cp www/config.production.js www/config.js   # vorübergehend, NICHT committen
npx cap sync android
cd android && ./gradlew assembleDebug        # oder assembleRelease für eine echte Veröffentlichung
git checkout www/config.js                   # Dev-Version wiederherstellen
```

`capacitor.config.json` hat `cleartext`/`allowMixedContent` nur wegen der lokalen `http://`-
Dev-API aktiv - für eine echte Veröffentlichung (nicht nur Testinstallation) sollte das wieder
entfernt werden, da die Produktiv-API ohnehin `https://` ist.
