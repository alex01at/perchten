-- Katalogdaten: feste Spieldefinition (Ausrüstungstypen + Qualitätsstufen), getrennt von
-- zufälligen Welt-/Laufzeitdaten (Events). Zahlen sind ausdrücklich Phase-1-Platzhalter,
-- noch nicht balanciert - vor echtem Spielbetrieb mit den tatsächlichen GameEngine-Formeln
-- gegenprüfen (gleiches Vorgehen wie bei Starforge/Vector Trek).

INSERT INTO equipment_types (id, name, type) VALUES
    (1, 'Holzmaske', 'maske'),
    (2, 'Fellgewand', 'fell'),
    (3, 'Schellenriemen', 'schellen'),
    (4, 'Rutenkette', 'kette'),
    (5, 'Fackel', 'fackel');

-- quality_level: 1 = einfach, 2 = geschnitzt, 3 = meisterhaft
INSERT INTO equipment_levels
    (equipment_type_id, quality_level, cost_holz, cost_fell, cost_metall, cost_pigment, craft_seconds, performance_value)
VALUES
    (1, 1, 20, 0, 0, 5, 600, 10),
    (1, 2, 50, 0, 5, 15, 1800, 25),
    (1, 3, 100, 0, 15, 30, 5400, 50),

    (2, 1, 0, 15, 0, 0, 600, 10),
    (2, 2, 0, 40, 0, 10, 1800, 25),
    (2, 3, 0, 90, 5, 20, 5400, 50),

    (3, 1, 0, 0, 10, 0, 450, 8),
    (3, 2, 0, 0, 25, 5, 1350, 20),
    (3, 3, 0, 0, 60, 10, 4000, 40),

    (4, 1, 0, 0, 15, 0, 450, 8),
    (4, 2, 0, 0, 35, 0, 1350, 20),
    (4, 3, 0, 0, 80, 0, 4000, 40),

    (5, 1, 10, 0, 0, 5, 300, 5),
    (5, 2, 25, 0, 5, 10, 900, 12),
    (5, 3, 50, 0, 10, 20, 2700, 24);
