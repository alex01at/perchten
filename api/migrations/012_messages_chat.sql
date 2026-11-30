-- Admin-Ankündigungen (werden allen Spielern über /api/state mitgegeben, unabhängig vom
-- Vereinsstatus) + Vereinschat (nur für Mitglieder/Obmann des jeweiligen Vereins, per Polling
-- abgerufen - kein WebSocket-Server, passt zur restlichen reinen REST-Architektur).
CREATE TABLE announcements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    body VARCHAR(2000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE club_chat_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    club_id INT NOT NULL,
    player_id INT NOT NULL,
    body VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    INDEX idx_club_chat_club_id_id (club_id, id)
);
