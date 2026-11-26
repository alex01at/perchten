-- Zirbenholz-spalten-Minispiel (Vorstufe-Ersatz für reines Holz-Sammeln). Serverseitig
-- verankert: chop_round_started_at hält den tatsächlichen Rundenstart (Server-Mikrosekunden),
-- der Client bekommt diesen Zeitpunkt zurück und animiert seine eigene Leiste lokal nach -
-- die TATSÄCHLICHE Trefferzone wird aber bei jedem Schlag erneut aus der verstrichenen
-- Server-Zeit berechnet, nie aus einem vom Client behaupteten Wert (sonst beliebig fälschbar).
ALTER TABLE players
    ADD COLUMN chop_round_started_at DOUBLE NULL,
    ADD COLUMN chop_swings_used TINYINT NOT NULL DEFAULT 0,
    ADD COLUMN last_chop_round_at DATETIME NULL;
