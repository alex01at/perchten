-- Vereins-Pendant zum mask_variants-Muster (Migration 013), aber per KAUF statt Qualitaetsstufe
-- freigeschaltet (einmal gekauft, dauerhaft besessen, frei waehlbar - wie bei Masken-Varianten,
-- nur die Freischalt-Bedingung ist "gekauft" statt "min_quality_level erreicht"). Rein
-- kosmetisch, kein mechanischer Effekt - gleiche Haltung wie Migration 013/014/015.
CREATE TABLE club_banners (
    id INT AUTO_INCREMENT PRIMARY KEY,
    banner_key VARCHAR(32) NOT NULL UNIQUE,
    name VARCHAR(60) NOT NULL,
    cost_credits INT NOT NULL,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO club_banners (banner_key, name, cost_credits, sort_order) VALUES
    ('gipfelkreuz',    'Gipfelkreuz ❖',       150, 1),
    ('flammenkranz',   'Flammenkranz 🔥',     150, 2),
    ('hirschgeweih',   'Hirschgeweih 🦌',     200, 3),
    ('schmiedehammer', 'Schmiedehammer ⚒️',   200, 4),
    ('bergmassiv',     'Bergmassiv 🏔️',       250, 5),
    ('axt_und_fell',   'Axt und Fell 🪓',     250, 6);

CREATE TABLE club_owned_banners (
    club_id INT NOT NULL,
    banner_key VARCHAR(32) NOT NULL,
    purchased_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (club_id, banner_key),
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE clubs
    ADD COLUMN banner_key VARCHAR(32) NULL,
    ADD COLUMN accent_color VARCHAR(7) NULL;
