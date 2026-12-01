CREATE TABLE player_daily_quests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    player_id INT NOT NULL,
    quest_date DATE NOT NULL,
    quest_key VARCHAR(40) NOT NULL,
    target INT NOT NULL,
    progress INT NOT NULL DEFAULT 0,
    completed TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_player_date_quest (player_id, quest_date, quest_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE players
    ADD COLUMN quest_streak_current INT NOT NULL DEFAULT 0,
    ADD COLUMN quest_streak_last_date DATE NULL;
