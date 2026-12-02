-- Gewichtete Event-Auslosung (ersetzt reinen Zufall durch einen Vorbereitungs-Score, siehe
-- GameEngine::clubPreparationScore()/weightedWinnerSelection()). preparation_bonus traegt den
-- einmaligen Score-Bonus eines eingesetzten Vorbereitungs-Tranks (Migration 022) - noetig, weil
-- der Score erst bei der AUFLOESUNG berechnet wird (nicht bei der Bewerbung selbst).
ALTER TABLE event_applications
    ADD COLUMN preparation_bonus INT NOT NULL DEFAULT 0;

INSERT INTO game_config (config_key, value, category, label, description) VALUES
    ('EVENT_PREP_BASELINE_WEIGHT', '30', 'events', 'Mindest-Vorbereitungsgewicht', 'Garantiertes Mindestgewicht jedes zugelassenen Bewerbers bei der Auslosung (Underdog-Chance, darf nie 0 sein)'),
    ('EVENT_PREP_MEMBER_LEVEL_WEIGHT', '8', 'events', 'Mitglieder-Level-Gewichtung', 'Multiplikator pro Mitglieds-Level (Top-min_members verfuegbare Mitglieder) im Vorbereitungs-Score'),
    ('EVENT_PREP_POTION_BONUS', '60', 'events', 'Vorbereitungs-Trank-Bonus', 'Einmaliger Vorbereitungs-Score-Bonus pro eingesetztem Vorbereitungs-Trank');
