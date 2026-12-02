-- Solo-Lauf: harte Vorlauf-Huerde vor Vereinsgruendung/-beitritt. hasOwnMaskeAndFell() allein
-- war zu trivial (sofort per personalCraft() erreichbar) - der Solo-Lauf fuegt eine zeitliche
-- Huerde hinzu: anmelden, dann bis zum geplanten Termin warten, wie bei Vereins-Veranstaltungen
-- (events/event_applications), aber OHNE Zufallsauslosung (siehe resolveDueSoloLaeufe() in
-- GameEngine.php) - ein einzelner Spieler soll nicht durch Pech beim allerersten Tor ins
-- Hauptspiel (Vereine) blockiert werden.
--
-- Bewusst EIGENE Tabellen statt Wiederverwendung von events/event_applications: dort ist
-- club_id NOT NULL mit ON DELETE CASCADE auf clubs - eine Umwidmung auf Spieler braeuchte zwei
-- einander ausschliessende nullable FKs. Das Ergebnis (bestanden/gescheitert) liegt direkt auf
-- der Bewerbungszeile (status), nicht in einer dritten Tabelle wie event_results - pro Bewerbung
-- gibt es (anders als bei Vereinen ueber Saisons) kein Aggregat, das eine eigene Tabelle
-- rechtfertigt.
CREATE TABLE solo_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    slot_at DATETIME NOT NULL,
    application_deadline DATETIME NOT NULL,
    min_equipment_quality TINYINT NOT NULL DEFAULT 0,
    reward_holz INT NOT NULL DEFAULT 0,
    reward_fell INT NOT NULL DEFAULT 0,
    reward_metall INT NOT NULL DEFAULT 0,
    reward_pigment INT NOT NULL DEFAULT 0,
    resolved TINYINT(1) NOT NULL DEFAULT 0,
    auto_generated TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Aufloesung erfolgt zum TERMIN (slot_at), nicht zur Bewerbungsfrist (application_deadline) -
-- bewusste Abweichung vom Vereins-Veranstaltungs-Vorbild. Wuerde man hier zur Bewerbungsfrist
-- aufloesen, koennte sich jemand eine Sekunde vor knapper Frist anmelden und praktisch ohne
-- Wartezeit "bestehen" - das widerspricht dem Zweck (zeitliche Huerde statt Zufall).
-- application_deadline bleibt die Grenze, bis zu der man sich noch ANMELDEN kann; slot_at ist
-- der Stichtag, an dem der Lauf tatsaechlich stattfindet und ausgewertet wird.
CREATE TABLE solo_event_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    solo_event_id INT NOT NULL,
    player_id INT NOT NULL,
    status ENUM('pending', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    reward_holz_awarded INT NOT NULL DEFAULT 0,
    reward_fell_awarded INT NOT NULL DEFAULT 0,
    reward_metall_awarded INT NOT NULL DEFAULT 0,
    reward_pigment_awarded INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    UNIQUE (solo_event_id, player_id),
    FOREIGN KEY (solo_event_id) REFERENCES solo_events(id) ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE players
    ADD COLUMN completed_solo_lauf TINYINT(1) NOT NULL DEFAULT 0;

-- Rueckwirkend: wer schon Mitglied/Obmann ist, hat das alte (trivialere) Tor bereits passiert -
-- nicht nachtraeglich aussperren.
UPDATE players p SET p.completed_solo_lauf = 1
WHERE EXISTS (SELECT 1 FROM club_members cm WHERE cm.player_id = p.id)
   OR EXISTS (SELECT 1 FROM clubs c WHERE c.obmann_player_id = p.id);

-- auto_generated markiert automatisch erzeugte Veranstaltungen rein zur Anzeige im Admin-Panel -
-- Admin::createEvent/deleteEvent funktionieren unveraendert auf denselben Zeilen.
ALTER TABLE events
    ADD COLUMN auto_generated TINYINT(1) NOT NULL DEFAULT 0;

INSERT INTO game_config (config_key, value, category, label, description) VALUES
    ('SOLO_LAUF_TARGET_OPEN_COUNT', '3', 'solo_lauf', 'Ziel-Anzahl offener Solo-Laeufe', 'ensureOpenSoloLaeufe() legt neue Laeufe an, bis mindestens so viele gleichzeitig offen sind'),
    ('SOLO_LAUF_DEADLINE_HOURS', '6', 'solo_lauf', 'Bewerbungsfrist ab jetzt (Stunden)', 'Stunden zwischen Erzeugung und Bewerbungsschluss eines neu generierten Solo-Laufs (vor game_speed-Skalierung)'),
    ('SOLO_LAUF_SLOT_HOURS', '12', 'solo_lauf', 'Termin ab jetzt (Stunden)', 'Stunden zwischen Erzeugung und Austragungstermin eines neu generierten Solo-Laufs (vor game_speed-Skalierung) - muss groesser als SOLO_LAUF_DEADLINE_HOURS sein'),
    ('SOLO_LAUF_REWARD_MATERIAL', '15', 'solo_lauf', 'Belohnung bei Bestehen (je Rohstoff)', 'Menge je Rohstoffart (Holz/Fell/Metall/Pigment), die ein generierter Solo-Lauf bei Bestehen ausschuettet - keine Kasse/Ansehen, players hat keine solchen Spalten'),
    ('EVENT_TARGET_OPEN_COUNT', '4', 'event_generator', 'Ziel-Anzahl offener Veranstaltungen', 'ensureOpenEvents() legt neue Veranstaltungen an, bis mindestens so viele gleichzeitig offen sind'),
    ('EVENT_DEADLINE_HOURS', '24', 'event_generator', 'Bewerbungsfrist ab jetzt (Stunden)', 'Stunden zwischen Erzeugung und Bewerbungsschluss einer neu generierten Veranstaltung (vor game_speed-Skalierung)'),
    ('EVENT_SLOT_HOURS', '48', 'event_generator', 'Termin ab jetzt (Stunden)', 'Stunden zwischen Erzeugung und Auftrittstermin einer neu generierten Veranstaltung (vor game_speed-Skalierung)'),
    ('EVENT_REWARD_CREDITS_BASE', '80', 'event_generator', 'Basis-Belohnung Kasse', 'Kassen-Belohnung generierter Veranstaltungen (Tier-1-Basis, skaliert mit der zufaelligen Stufe 1-3)'),
    ('EVENT_REWARD_REPUTATION_BASE', '15', 'event_generator', 'Basis-Belohnung Ansehen', 'Ansehen-Belohnung generierter Veranstaltungen (Tier-1-Basis, skaliert mit der zufaelligen Stufe 1-3)');
