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
