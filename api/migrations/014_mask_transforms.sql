-- Freie Platzierung (Position/Drehung/Größe) der Maske-Baukasten-Overlays, pro Spieler UND pro
-- gewählter Variante einzeln gemerkt (wechselt man z.B. von "kurz_gerade" zurück zu
-- "geschwungen", passt wieder die dafür zuletzt gespeicherte Platzierung). Fehlt eine Zeile für
-- slot+variant_key, gilt die eingebaute Standard-Verankerung (siehe MASK_OVERLAY_ANCHOR/
-- HORN_PIVOT/FACEPAINT_PIVOT in app.js) unverändert (offset 0/0, Drehung 0, Größe 1).
CREATE TABLE player_mask_transforms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    slot ENUM('horn', 'facepaint') NOT NULL,
    variant_key VARCHAR(32) NOT NULL,
    offset_x FLOAT NOT NULL DEFAULT 0,
    offset_y FLOAT NOT NULL DEFAULT 0,
    rotation FLOAT NOT NULL DEFAULT 0,
    scale FLOAT NOT NULL DEFAULT 1,
    UNIQUE (player_id, slot, variant_key),
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
