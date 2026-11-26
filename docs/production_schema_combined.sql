-- Kombiniertes Schema für den EINMALIGEN manuellen Import über phpMyAdmin (kein SSH auf
-- dem Produktiv-Server vorhanden, daher kann api/bin/migrate.php dort nicht laufen).
-- Generiert aus api/migrations/001 bis 009, siehe docs/DEPLOY.md für die Anleitung.
-- Diese Datei NICHT in künftige automatische Migrationen einbeziehen.

-- ========== 001_schema.sql ==========
CREATE TABLE players (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(64) NOT NULL UNIQUE,
    username VARCHAR(40) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    device_label VARCHAR(60) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ein Verein pro Obmann (UNIQUE auf obmann_player_id) - ein Spieler gründet höchstens einen.
-- Ressourcen als flache Spalten (wie base.titan/deuterium bei Starforge), da die Materialmenge
-- fest und klein ist - kein eigenes Inventar-Tabellen-Overhead nötig.
CREATE TABLE clubs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    obmann_player_id INT NOT NULL UNIQUE,
    level INT NOT NULL DEFAULT 1,
    workshop_level INT NOT NULL DEFAULT 1,
    reputation INT NOT NULL DEFAULT 0,
    credits INT NOT NULL DEFAULT 0,
    holz INT NOT NULL DEFAULT 0,
    fell INT NOT NULL DEFAULT 0,
    metall INT NOT NULL DEFAULT 0,
    pigment INT NOT NULL DEFAULT 0,
    last_tick_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (obmann_player_id) REFERENCES players(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Performende Mitglieder (nicht der Obmann selbst - der ist rein über clubs.obmann_player_id
-- verwaltet). UNIQUE auf player_id: ein Spieler ist höchstens bei einem Verein Mitglied, und
-- Mitgliedschaft + eigener Verein (Obmann) schließen sich laut Konzept gegenseitig aus - wird
-- in der Anwendungslogik (GameEngine) geprüft, nicht per Constraint über beide Tabellen hinweg.
CREATE TABLE club_members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    club_id INT NOT NULL,
    player_id INT NOT NULL UNIQUE,
    role ENUM('treiber', 'kappler', 'fackeltraeger', 'musikant', 'vorsteher') NOT NULL,
    level INT NOT NULL DEFAULT 1,
    experience INT NOT NULL DEFAULT 0,
    status ENUM('available', 'injured', 'training') NOT NULL DEFAULT 'available',
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Katalog: Ausrüstungstypen und ihre Qualitätsstufen (feste Spieldefinition, siehe 002).
CREATE TABLE equipment_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(40) NOT NULL,
    type ENUM('maske', 'fell', 'schellen', 'kette', 'fackel') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE equipment_levels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    equipment_type_id INT NOT NULL,
    quality_level TINYINT NOT NULL,
    cost_holz INT NOT NULL DEFAULT 0,
    cost_fell INT NOT NULL DEFAULT 0,
    cost_metall INT NOT NULL DEFAULT 0,
    cost_pigment INT NOT NULL DEFAULT 0,
    craft_seconds INT NOT NULL,
    performance_value INT NOT NULL,
    UNIQUE (equipment_type_id, quality_level),
    FOREIGN KEY (equipment_type_id) REFERENCES equipment_types(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tatsächlich hergestellte/besessene Ausrüstung eines Vereins.
CREATE TABLE club_equipment (
    id INT AUTO_INCREMENT PRIMARY KEY,
    club_id INT NOT NULL,
    equipment_type_id INT NOT NULL,
    quality_level TINYINT NOT NULL,
    condition_percent TINYINT NOT NULL DEFAULT 100,
    assigned_member_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (equipment_type_id) REFERENCES equipment_types(id),
    FOREIGN KEY (assigned_member_id) REFERENCES club_members(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Werkstatt-Warteschlange, Level+Warteschlange-Muster (wie base_build_queue/base_ship_queue
-- bei Starforge): Kosten werden beim Einreihen abgebucht, virtuelle Zeitverkettung beim
-- Abarbeiten fälliger Aufträge.
CREATE TABLE workshop_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    club_id INT NOT NULL,
    equipment_type_id INT NOT NULL,
    quality_level TINYINT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    started_at DATETIME NOT NULL,
    finishes_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (equipment_type_id) REFERENCES equipment_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Trainings-Warteschlange (Mitglieder-Level), gleiches Muster.
CREATE TABLE training_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    club_id INT NOT NULL,
    member_id INT NOT NULL,
    target_level INT NOT NULL,
    started_at DATETIME NOT NULL,
    finishes_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES club_members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mitgliedsbewerbungen: der Obmann sieht die mitgeschickte Maske (Vorschau) und entscheidet.
CREATE TABLE applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    club_id INT NOT NULL,
    requested_role ENUM('treiber', 'kappler', 'fackeltraeger', 'musikant', 'vorsteher') NOT NULL,
    preview_equipment_type_id INT NULL,
    preview_quality_level TINYINT NULL,
    status ENUM('pending', 'accepted', 'rejected') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME NULL,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (preview_equipment_type_id) REFERENCES equipment_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Veranstaltungen (Buchungs-Slots). Werden laufend generiert (Phase 2, Event-Generator),
-- nicht Teil der festen Katalogdaten.
CREATE TABLE events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    tier TINYINT NOT NULL,
    slot_at DATETIME NOT NULL,
    application_deadline DATETIME NOT NULL,
    min_members INT NOT NULL,
    min_equipment_quality TINYINT NOT NULL,
    max_winners TINYINT NOT NULL DEFAULT 1,
    reward_credits INT NOT NULL,
    reward_reputation INT NOT NULL,
    resolved TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bewerbungen von Vereinen um einen Buchungs-Slot. Bei Ablauf der Bewerbungsfrist wählt ein
-- Zufallsgenerator unter den Bewerbern die Gewinner (max_winners) aus.
CREATE TABLE event_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    club_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (event_id, club_id),
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE event_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    club_id INT NOT NULL,
    outcome ENUM('won', 'lost') NOT NULL,
    reward_credits_awarded INT NOT NULL DEFAULT 0,
    reward_reputation_awarded INT NOT NULL DEFAULT 0,
    resolved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========== 002_catalog_data.sql ==========
-- Katalogdaten: feste Spieldefinition (Ausrüstungstypen + Qualitätsstufen), getrennt von
-- zufälligen Welt-/Laufzeitdaten (Events). Zahlen sind ausdrücklich Phase-1-Platzhalter,
-- noch nicht balanciert - vor echtem Spielbetrieb mit den tatsächlichen GameEngine-Formeln
-- gegenprüfen (gleiches Vorgehen wie bei Starforge/Vector Trek).

INSERT INTO equipment_types (id, name, type) VALUES
    (1, 'Holzmaske', 'maske'),
    (2, 'Fellgewand', 'fell'),
    (3, 'Schellenriemen', 'schellen'),
    (4, 'Rutenkette', 'kette'),
    (5, 'Fackel', 'fackel');

-- quality_level: 1 = einfach, 2 = geschnitzt, 3 = meisterhaft
INSERT INTO equipment_levels
    (equipment_type_id, quality_level, cost_holz, cost_fell, cost_metall, cost_pigment, craft_seconds, performance_value)
VALUES
    (1, 1, 20, 0, 0, 5, 600, 10),
    (1, 2, 50, 0, 5, 15, 1800, 25),
    (1, 3, 100, 0, 15, 30, 5400, 50),

    (2, 1, 0, 15, 0, 0, 600, 10),
    (2, 2, 0, 40, 0, 10, 1800, 25),
    (2, 3, 0, 90, 5, 20, 5400, 50),

    (3, 1, 0, 0, 10, 0, 450, 8),
    (3, 2, 0, 0, 25, 5, 1350, 20),
    (3, 3, 0, 0, 60, 10, 4000, 40),

    (4, 1, 0, 0, 15, 0, 450, 8),
    (4, 2, 0, 0, 35, 0, 1350, 20),
    (4, 3, 0, 0, 80, 0, 4000, 40),

    (5, 1, 10, 0, 0, 5, 300, 5),
    (5, 2, 25, 0, 5, 10, 900, 12),
    (5, 3, 50, 0, 10, 20, 2700, 24);

-- ========== 003_personal_progression.sql ==========
-- Vorstufe vor dem Vereinsleben: ein Spieler ohne Verein sammelt eigenes Material und bastelt
-- sich eine erste, einfache Maske + ein Fell SELBST, bevor er einen Verein gründen oder einem
-- beitreten darf (Nutzer-Korrektur: "sollte erst aktiv machbar sein wenn der Spieler eine Maske
-- und ein Fell hat"). Eigene Ressourcen-Spalten auf players, analog zu clubs.

ALTER TABLE players
    ADD COLUMN holz INT NOT NULL DEFAULT 0,
    ADD COLUMN fell INT NOT NULL DEFAULT 0,
    ADD COLUMN metall INT NOT NULL DEFAULT 0,
    ADD COLUMN pigment INT NOT NULL DEFAULT 0,
    ADD COLUMN last_gather_at DATETIME NULL;

-- Persönlicher Besitz VOR einem Verein - ohne club_id, da noch keiner existiert. Wird beim
-- Gründen/Beitreten vollständig in club_equipment überführt (siehe GameEngine).
CREATE TABLE player_equipment (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    equipment_type_id INT NOT NULL,
    quality_level TINYINT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    FOREIGN KEY (equipment_type_id) REFERENCES equipment_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ========== 004_gender.sql ==========
-- Geschlechtswahl bei der Registrierung - bestimmt nur die Avatar-Darstellung (Startschirm:
-- "ein kompletter, noch ganz normaler Mensch"), keine Spiellogik hängt daran.
ALTER TABLE players
    ADD COLUMN gender ENUM('maennlich', 'weiblich') NOT NULL DEFAULT 'maennlich';

-- ========== 005_chop_minigame.sql ==========
-- Zirbenholz-spalten-Minispiel (Vorstufe-Ersatz für reines Holz-Sammeln). Serverseitig
-- verankert: chop_round_started_at hält den tatsächlichen Rundenstart (Server-Mikrosekunden),
-- der Client bekommt diesen Zeitpunkt zurück und animiert seine eigene Leiste lokal nach -
-- die TATSÄCHLICHE Trefferzone wird aber bei jedem Schlag erneut aus der verstrichenen
-- Server-Zeit berechnet, nie aus einem vom Client behaupteten Wert (sonst beliebig fälschbar).
ALTER TABLE players
    ADD COLUMN chop_round_started_at DOUBLE NULL,
    ADD COLUMN chop_swings_used TINYINT NOT NULL DEFAULT 0,
    ADD COLUMN last_chop_round_at DATETIME NULL;

-- ========== 006_event_material_rewards.sql ==========
-- Veranstaltungen sollen für den Gewinner-Verein nicht nur Kasse+Ansehen bringen, sondern auch
-- Rohstoffe ("Spenden" der Dorfbewohner nach einem gelungenen Auftritt) - macht Auftritte zur
-- zweiten echten Rohstoffquelle neben Sammeln/Zirbenholz-Minispiel.
ALTER TABLE events
    ADD COLUMN reward_holz INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_fell INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_metall INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_pigment INT NOT NULL DEFAULT 0;

ALTER TABLE event_results
    ADD COLUMN reward_holz_awarded INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_fell_awarded INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_metall_awarded INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_pigment_awarded INT NOT NULL DEFAULT 0;

-- ========== 007_fell_minigame.sql ==========
-- "Fell striegeln"-Minispiel (Vorstufe-Ersatz für reines Fell-Sammeln, analog zum
-- Zirbenholz-Spalten für Holz). Anders als beim Hacken (fester Sinus-Takt pro Schlag) ist das
-- hier ein freies 15s-Wisch-Minispiel ohne serverseitig nachrechenbare Formel - der Server kann
-- also nur die Rundengrenzen (Start/Ablauf/Cooldown) und die Belohnung aus der vom Client
-- gemeldeten Anzahl gesäuberter Flecken durchsetzen, nicht die Wisch-Bewegung selbst
-- nachvalidieren (dokumentierte Einschränkung, siehe Projekt-Memory).
ALTER TABLE players
    ADD COLUMN fell_round_started_at DOUBLE NULL,
    ADD COLUMN last_fell_round_at DATETIME NULL;

-- ========== 008_forge_minigame.sql ==========
-- "In der Schmiede"-Minispiel (Vorstufe-Ersatz für reines Metall-Sammeln, dritte Variante nach
-- Zirbenholz-Spalten/Fell-striegeln). Anders als beim Fell-striegeln ist hier wieder eine
-- deterministische Formel möglich (Hitze fällt mit fester Rate, Blasebalg erhöht sie um einen
-- festen Betrag) - der Server kann die aktuelle Hitze jederzeit aus dem zuletzt gespeicherten
-- Wert + verstrichener Zeit neu berechnen, genau wie beim Hack-Minispiel voll serverautoritativ.
ALTER TABLE players
    ADD COLUMN forge_round_started_at DOUBLE NULL,
    ADD COLUMN forge_heat DOUBLE NOT NULL DEFAULT 0,
    ADD COLUMN forge_heat_updated_at DOUBLE NULL,
    ADD COLUMN forge_progress_metall INT NOT NULL DEFAULT 0,
    ADD COLUMN last_forge_round_at DATETIME NULL;

-- ========== 009_admin_panel.sql ==========
-- Admin-Panel: eigene Token-Tabelle (gleiches Muster wie user_tokens, aber unabhängig von
-- Spielern - ein einzelnes Admin-Passwort in config.php, siehe AdminAuth.php) + eine
-- Konfigurationstabelle, die die bisher hart codierten Spielbalance-Konstanten aus
-- GameEngine.php ablöst (siehe GameConfig.php) - zur Laufzeit über das Admin-Panel änderbar,
-- ohne Code-Deploy.
CREATE TABLE admin_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE game_config (
    config_key VARCHAR(64) PRIMARY KEY,
    value VARCHAR(32) NOT NULL,
    category VARCHAR(20) NOT NULL,
    description VARCHAR(255) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO game_config (config_key, value, category, description) VALUES
    ('BASE_HOLZ_PER_HOUR', '20', 'produktion', 'Vereins-Grundproduktion Holz pro Stunde (unabhängig vom Werkstatt-Level)'),
    ('BASE_FELL_PER_HOUR', '10', 'produktion', 'Vereins-Grundproduktion Fell pro Stunde'),
    ('BASE_METALL_PER_HOUR', '8', 'produktion', 'Vereins-Grundproduktion Metall pro Stunde'),
    ('BASE_PIGMENT_PER_HOUR', '5', 'produktion', 'Vereins-Grundproduktion Pigment pro Stunde'),

    ('MEMBER_CAP_BASE', '2', 'verein', 'Mitglieder-Obergrenze bei Vereins-Level 0'),
    ('MEMBER_CAP_PER_LEVEL', '2', 'verein', 'Zusätzliche Mitglieder-Obergrenze je Vereins-Level'),

    ('TRAINING_SECONDS_PER_LEVEL', '1800', 'training', 'Trainingsdauer in Sekunden je Ziel-Level (vor game_speed-Skalierung)'),
    ('TRAINING_CREDITS_PER_LEVEL', '50', 'training', 'Trainingskosten in Kasse je Ziel-Level'),

    ('GATHER_AMOUNT', '5', 'sammeln', 'Menge je Klick beim einfachen Sammler (aktuell nur Pigment)'),
    ('GATHER_COOLDOWN_SECONDS', '20', 'sammeln', 'Abklingzeit des einfachen Klick-Sammlers in Sekunden (vor game_speed-Skalierung)'),

    ('CHOP_PERIOD_SECONDS', '1.6', 'minispiel_holz', 'Zirbenholz: Dauer eines vollen Pendel-Durchlaufs in Sekunden'),
    ('CHOP_SWINGS_PER_ROUND', '3', 'minispiel_holz', 'Zirbenholz: Anzahl Schläge pro Runde'),
    ('CHOP_PERFECT_HALF_WIDTH', '5', 'minispiel_holz', 'Zirbenholz: Halbbreite der "perfekt"-Zone (Positionseinheiten 0-100)'),
    ('CHOP_GOOD_HALF_WIDTH', '45', 'minispiel_holz', 'Zirbenholz: Halbbreite der "gut"-Zone (Positionseinheiten 0-100)'),
    ('CHOP_PERFECT_REWARD', '5', 'minispiel_holz', 'Zirbenholz: Holz-Belohnung für einen perfekten Treffer'),
    ('CHOP_GOOD_REWARD', '2', 'minispiel_holz', 'Zirbenholz: Holz-Belohnung für einen guten Treffer'),
    ('CHOP_ROUND_COOLDOWN_SECONDS', '15', 'minispiel_holz', 'Zirbenholz: Abklingzeit zwischen Runden in Sekunden (vor game_speed-Skalierung)'),

    ('FELL_ROUND_DURATION_SECONDS', '15', 'minispiel_fell', 'Fell striegeln: Rundendauer in Sekunden'),
    ('FELL_ROUND_GRACE_SECONDS', '5', 'minispiel_fell', 'Fell striegeln: zusätzliche Gnadenfrist für den Abschluss-Aufruf in Sekunden'),
    ('FELL_ROUND_COOLDOWN_SECONDS', '20', 'minispiel_fell', 'Fell striegeln: Abklingzeit zwischen Runden in Sekunden (vor game_speed-Skalierung)'),
    ('FELL_SPOTS_PER_ROUND', '7', 'minispiel_fell', 'Fell striegeln: Anzahl Schmutz-Flecken pro Runde'),
    ('FELL_PER_SPOT_REWARD', '3', 'minispiel_fell', 'Fell striegeln: Fell-Belohnung je gesäubertem Fleck'),
    ('FELL_BONUS_PERCENT', '20', 'minispiel_fell', 'Fell striegeln: Bonus in Prozent bei vollständiger Säuberung innerhalb der Zeit'),

    ('FORGE_ROUND_SECONDS', '20', 'minispiel_schmiede', 'In der Schmiede: Rundendauer in Sekunden'),
    ('FORGE_ROUND_COOLDOWN_SECONDS', '20', 'minispiel_schmiede', 'In der Schmiede: Abklingzeit zwischen Runden in Sekunden (vor game_speed-Skalierung)'),
    ('FORGE_DECAY_PER_SECOND', '5', 'minispiel_schmiede', 'In der Schmiede: Hitze-Zerfall in Prozentpunkten pro Sekunde'),
    ('FORGE_BELLOWS_BOOST', '10', 'minispiel_schmiede', 'In der Schmiede: Hitze-Zugewinn in Prozentpunkten je Blasebalg-Antippen'),
    ('FORGE_OPTIMAL_MIN', '60', 'minispiel_schmiede', 'In der Schmiede: untere Grenze der optimalen Hitze-Zone (Prozent)'),
    ('FORGE_OPTIMAL_MAX', '90', 'minispiel_schmiede', 'In der Schmiede: obere Grenze der optimalen Hitze-Zone (Prozent)'),
    ('FORGE_COLD_THRESHOLD', '40', 'minispiel_schmiede', 'In der Schmiede: unterhalb dieser Hitze gilt ein Schlag als "zu kalt" (Prozent)'),
    ('FORGE_OVERHEAT_THRESHOLD', '95', 'minispiel_schmiede', 'In der Schmiede: oberhalb dieser Hitze gilt ein Schlag als "zu heiß" (Prozent)'),
    ('FORGE_HIT_REWARD_GOOD', '3', 'minispiel_schmiede', 'In der Schmiede: Metall-Belohnung für einen Treffer in der optimalen Zone'),
    ('FORGE_HIT_REWARD_OK', '1', 'minispiel_schmiede', 'In der Schmiede: Metall-Belohnung für einen Treffer in einer Zwischenzone'),
    ('FORGE_TARGET_METALL', '30', 'minispiel_schmiede', 'In der Schmiede: Fortschrittsziel in Metall, das eine Runde vorzeitig beendet');

-- Tracking-Tabelle anlegen und alle bisherigen Migrationen als 'bereits angewendet' markieren -
-- falls später doch noch SSH-Zugriff dazukommt und api/bin/migrate.php genutzt werden soll,
-- verhindert das ein versehentliches erneutes Anwenden dieser 9 Dateien.
CREATE TABLE IF NOT EXISTS schema_migrations (
    filename VARCHAR(120) PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO schema_migrations (filename) VALUES
    ('001_schema.sql'),
    ('002_catalog_data.sql'),
    ('003_personal_progression.sql'),
    ('004_gender.sql'),
    ('005_chop_minigame.sql'),
    ('006_event_material_rewards.sql'),
    ('007_fell_minigame.sql'),
    ('008_forge_minigame.sql'),
    ('009_admin_panel.sql');
