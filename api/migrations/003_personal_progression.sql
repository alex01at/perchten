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
