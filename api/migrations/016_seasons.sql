CREATE TABLE seasons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NULL,
    bonus_credits_rank1 INT NOT NULL DEFAULT 0,
    bonus_credits_rank2 INT NOT NULL DEFAULT 0,
    bonus_credits_rank3 INT NOT NULL DEFAULT 0,
    bonus_reputation_rank1 INT NOT NULL DEFAULT 0,
    bonus_reputation_rank2 INT NOT NULL DEFAULT 0,
    bonus_reputation_rank3 INT NOT NULL DEFAULT 0,
    resolved TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE events
    ADD COLUMN season_id INT NULL,
    ADD COLUMN is_finale TINYINT(1) NOT NULL DEFAULT 0,
    ADD FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE SET NULL;

CREATE TABLE season_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    season_id INT NOT NULL,
    club_id INT NOT NULL,
    rank_position TINYINT NOT NULL,
    reputation_earned INT NOT NULL,
    bonus_credits_awarded INT NOT NULL DEFAULT 0,
    bonus_reputation_awarded INT NOT NULL DEFAULT 0,
    resolved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (season_id) REFERENCES seasons(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
