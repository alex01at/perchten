-- "In der Schmiede"-Minispiel (Vorstufe-Ersatz für reines Metall-Sammeln, dritte Variante nach
-- Zirbenholz-Spalten/Fell-striegeln). Anders als beim Fell-striegeln ist hier wieder eine
-- deterministische Formel möglich (Hitze fällt mit fester Rate, Blasebalg erhöht sie um einen
-- festen Betrag) - der Server kann die aktuelle Hitze jederzeit aus dem zuletzt gespeicherten
-- Wert + verstrichener Zeit neu berechnen, genau wie beim Hack-Minispiel voll serverautoritativ.
ALTER TABLE players
    ADD COLUMN forge_round_started_at DOUBLE NULL,
    ADD COLUMN forge_heat DOUBLE NOT NULL DEFAULT 0,
    ADD COLUMN forge_heat_updated_at DOUBLE NULL,
    ADD COLUMN forge_progress_metall INT NOT NULL DEFAULT 0,
    ADD COLUMN last_forge_round_at DATETIME NULL;
