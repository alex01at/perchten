-- "Farben-Merkspiel"-Minispiel (Vorstufe-Ersatz für reines Pigment-Sammeln, vierte und letzte
-- Minispiel-Variante nach Zirbenholz-Spalten/Fell-striegeln/In der Schmiede - damit hat kein
-- Material mehr den einfachen Klick-Sammler). Server generiert die komplette Zufallsfolge beim
-- Start und speichert sie - voll serverautoritativ validierbar (im Gegensatz zum Fell-
-- striegeln), da jeder Tipp exakt mit der gespeicherten Folge verglichen werden kann.
ALTER TABLE players
    ADD COLUMN colormatch_sequence VARCHAR(20) NULL,
    ADD COLUMN colormatch_round TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN last_colormatch_round_at DATETIME NULL;

INSERT INTO game_config (config_key, value, category, label, description) VALUES
    ('COLORMATCH_ROUNDS', '5', 'minispiel_pigment', 'Anzahl Runden', 'Farben-Merkspiel: Gesamtzahl der Runden (Folge wächst jede Runde um eine Farbe)'),
    ('COLORMATCH_COLOR_COUNT', '4', 'minispiel_pigment', 'Anzahl Farben', 'Farben-Merkspiel: Anzahl verschiedener Farben im Topf'),
    ('COLORMATCH_REWARD_BASE', '2', 'minispiel_pigment', 'Belohnung Runde 1', 'Farben-Merkspiel: Pigment-Belohnung für die erste korrekt geschaffte Runde'),
    ('COLORMATCH_REWARD_STEP', '1', 'minispiel_pigment', 'Steigerung je Runde', 'Farben-Merkspiel: zusätzliche Pigment-Belohnung je weiterer geschaffter Runde'),
    ('COLORMATCH_CONSOLATION_MIN', '5', 'minispiel_pigment', 'Mindest-Trostpreis bei Scheitern', 'Farben-Merkspiel: Mindestbelohnung in Pigment, auch wenn schon die erste Runde misslingt'),
    ('COLORMATCH_ROUND_COOLDOWN_SECONDS', '20', 'minispiel_pigment', 'Abklingzeit zwischen Versuchen (Sekunden)', 'Farben-Merkspiel: Abklingzeit zwischen Versuchen in Sekunden (vor game_speed-Skalierung)');
