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
