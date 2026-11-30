-- Rein kosmetischer Maske-Baukasten: Hörner und Bemalung unabhängig wählbar, OHNE Einfluss auf
-- quality_level/performance_value/Shop-Kosten (die bleiben die einzige Mechanik-relevante
-- Größe). Erste Varianten sind einfache Vektor/SVG-Overlays (siehe MASK_VARIANT_ART in app.js),
-- da es noch keine fotografischen Einzel-Ebenen für Hörner/Bemalung gibt - image_path ist für
-- spätere fotografische Varianten vorgesehen, bis dahin ungenutzt.
CREATE TABLE mask_variants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slot ENUM('horn', 'facepaint') NOT NULL,
    variant_key VARCHAR(32) NOT NULL,
    name VARCHAR(60) NOT NULL,
    min_quality_level TINYINT NOT NULL DEFAULT 1,
    image_path VARCHAR(255) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    UNIQUE (slot, variant_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO mask_variants (slot, variant_key, name, min_quality_level, sort_order) VALUES
    ('horn', 'kurz_gerade',    'Kurze gerade Hörner',   1, 1),
    ('horn', 'geschwungen',    'Geschwungene Hörner',   1, 2),
    ('horn', 'lang_gedreht',   'Lange gedrehte Hörner', 2, 3),
    ('facepaint', 'streifen_schlicht', 'Schlichte Streifen', 1, 1),
    ('facepaint', 'punkte',             'Punktmuster',        1, 2),
    ('facepaint', 'zickzack',           'Zickzack-Bemalung',  2, 3);

-- NULL = "Legacy-Look" (bisheriges Verhalten je Geschlecht/Qualität, kein Overlay) - bestehende
-- Spieler sehen beim Deploy keine Änderung, bis sie aktiv eine Variante wählen.
ALTER TABLE players
    ADD COLUMN mask_horn_variant VARCHAR(32) NULL,
    ADD COLUMN mask_facepaint_variant VARCHAR(32) NULL;
