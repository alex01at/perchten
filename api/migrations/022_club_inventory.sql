-- Zwei feste Verbrauchsgegenstaende (kein generisches Item-System - bewusst, siehe Konzept):
-- Eilauftrag (Werkstatt-Auftrag sofort fertigstellen) und Vorbereitungs-Trank (einmaliger
-- Score-Bonus bei Event-Bewerbung, siehe GameEngine::applyToEvent()). UNIQUE(club_id, item_key)
-- erlaubt ein einfaches "quantity = quantity + 1"-Upsert beim Kauf.
CREATE TABLE club_inventory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    club_id INT NOT NULL,
    item_key ENUM('eilauftrag', 'vorbereitungstrank') NOT NULL,
    quantity INT NOT NULL DEFAULT 0,
    UNIQUE (club_id, item_key),
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
