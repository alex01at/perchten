-- Lesbarer Anzeigename je Config-Key fürs Admin-Panel (Spielbalance-Tab zeigte bisher nur den
-- rohen technischen Key wie "FORGE_TARGET_METALL") - die Beschreibung bleibt zusätzlich
-- erhalten, der Key selbst auch (kleingedruckt, zur eindeutigen Identifikation).
ALTER TABLE game_config ADD COLUMN label VARCHAR(80) NOT NULL DEFAULT '';

UPDATE game_config SET label = CASE config_key
    WHEN 'BASE_HOLZ_PER_HOUR' THEN 'Holz-Grundproduktion (pro Stunde)'
    WHEN 'BASE_FELL_PER_HOUR' THEN 'Fell-Grundproduktion (pro Stunde)'
    WHEN 'BASE_METALL_PER_HOUR' THEN 'Metall-Grundproduktion (pro Stunde)'
    WHEN 'BASE_PIGMENT_PER_HOUR' THEN 'Pigment-Grundproduktion (pro Stunde)'

    WHEN 'MEMBER_CAP_BASE' THEN 'Mitglieder-Obergrenze (Basis)'
    WHEN 'MEMBER_CAP_PER_LEVEL' THEN 'Mitglieder-Obergrenze je Level'

    WHEN 'TRAINING_SECONDS_PER_LEVEL' THEN 'Trainingsdauer je Level (Sekunden)'
    WHEN 'TRAINING_CREDITS_PER_LEVEL' THEN 'Trainingskosten je Level (Kasse)'

    WHEN 'GATHER_AMOUNT' THEN 'Sammelmenge pro Klick'
    WHEN 'GATHER_COOLDOWN_SECONDS' THEN 'Sammel-Abklingzeit (Sekunden)'

    WHEN 'CHOP_PERIOD_SECONDS' THEN 'Pendel-Periode (Sekunden)'
    WHEN 'CHOP_SWINGS_PER_ROUND' THEN 'Schläge pro Runde'
    WHEN 'CHOP_PERFECT_HALF_WIDTH' THEN 'Breite der "perfekt"-Zone'
    WHEN 'CHOP_GOOD_HALF_WIDTH' THEN 'Breite der "gut"-Zone'
    WHEN 'CHOP_PERFECT_REWARD' THEN 'Belohnung bei perfektem Treffer'
    WHEN 'CHOP_GOOD_REWARD' THEN 'Belohnung bei gutem Treffer'
    WHEN 'CHOP_ROUND_COOLDOWN_SECONDS' THEN 'Abklingzeit zwischen Runden (Sekunden)'

    WHEN 'FELL_ROUND_DURATION_SECONDS' THEN 'Rundendauer (Sekunden)'
    WHEN 'FELL_ROUND_GRACE_SECONDS' THEN 'Gnadenfrist für Abschluss (Sekunden)'
    WHEN 'FELL_ROUND_COOLDOWN_SECONDS' THEN 'Abklingzeit zwischen Runden (Sekunden)'
    WHEN 'FELL_SPOTS_PER_ROUND' THEN 'Anzahl Flecken pro Runde'
    WHEN 'FELL_PER_SPOT_REWARD' THEN 'Belohnung je Fleck'
    WHEN 'FELL_BONUS_PERCENT' THEN 'Bonus bei vollständiger Säuberung (%)'

    WHEN 'FORGE_ROUND_SECONDS' THEN 'Rundendauer (Sekunden)'
    WHEN 'FORGE_ROUND_COOLDOWN_SECONDS' THEN 'Abklingzeit zwischen Runden (Sekunden)'
    WHEN 'FORGE_DECAY_PER_SECOND' THEN 'Hitze-Zerfall pro Sekunde (%)'
    WHEN 'FORGE_BELLOWS_BOOST' THEN 'Hitze-Zugewinn je Blasebalg-Tipp (%)'
    WHEN 'FORGE_OPTIMAL_MIN' THEN 'Untere Grenze optimale Hitze-Zone (%)'
    WHEN 'FORGE_OPTIMAL_MAX' THEN 'Obere Grenze optimale Hitze-Zone (%)'
    WHEN 'FORGE_COLD_THRESHOLD' THEN 'Schwelle "zu kalt" (%)'
    WHEN 'FORGE_OVERHEAT_THRESHOLD' THEN 'Schwelle "zu heiß" (%)'
    WHEN 'FORGE_HIT_REWARD_GOOD' THEN 'Belohnung bei optimalem Treffer'
    WHEN 'FORGE_HIT_REWARD_OK' THEN 'Belohnung bei Zwischenzonen-Treffer'
    WHEN 'FORGE_TARGET_METALL' THEN 'Fortschrittsziel (Metall)'
END;
