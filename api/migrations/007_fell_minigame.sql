-- "Fell striegeln"-Minispiel (Vorstufe-Ersatz für reines Fell-Sammeln, analog zum
-- Zirbenholz-Spalten für Holz). Anders als beim Hacken (fester Sinus-Takt pro Schlag) ist das
-- hier ein freies 15s-Wisch-Minispiel ohne serverseitig nachrechenbare Formel - der Server kann
-- also nur die Rundengrenzen (Start/Ablauf/Cooldown) und die Belohnung aus der vom Client
-- gemeldeten Anzahl gesäuberter Flecken durchsetzen, nicht die Wisch-Bewegung selbst
-- nachvalidieren (dokumentierte Einschränkung, siehe Projekt-Memory).
ALTER TABLE players
    ADD COLUMN fell_round_started_at DOUBLE NULL,
    ADD COLUMN last_fell_round_at DATETIME NULL;
