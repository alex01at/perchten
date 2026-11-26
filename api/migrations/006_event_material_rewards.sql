-- Veranstaltungen sollen für den Gewinner-Verein nicht nur Kasse+Ansehen bringen, sondern auch
-- Rohstoffe ("Spenden" der Dorfbewohner nach einem gelungenen Auftritt) - macht Auftritte zur
-- zweiten echten Rohstoffquelle neben Sammeln/Zirbenholz-Minispiel.
ALTER TABLE events
    ADD COLUMN reward_holz INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_fell INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_metall INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_pigment INT NOT NULL DEFAULT 0;

ALTER TABLE event_results
    ADD COLUMN reward_holz_awarded INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_fell_awarded INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_metall_awarded INT NOT NULL DEFAULT 0,
    ADD COLUMN reward_pigment_awarded INT NOT NULL DEFAULT 0;
