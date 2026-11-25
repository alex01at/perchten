-- Geschlechtswahl bei der Registrierung - bestimmt nur die Avatar-Darstellung (Startschirm:
-- "ein kompletter, noch ganz normaler Mensch"), keine Spiellogik hängt daran.
ALTER TABLE players
    ADD COLUMN gender ENUM('maennlich', 'weiblich') NOT NULL DEFAULT 'maennlich';
