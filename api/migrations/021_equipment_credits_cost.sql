-- Zweiter Beschaffungsweg neben queueWorkshopItem(): sofort gegen Kasse statt Material+Zeit
-- (siehe GameEngine::buyClubEquipmentWithCredits()). Preise bewusst so gestaffelt, dass Qualitaet
-- 3 mehr kostet als ein einzelner Veranstaltungsgewinn (EVENT_REWARD_CREDITS_BASE=80 * Tier 1-3
-- = 80/160/240) - ein Verein soll sich NICHT nach einem einzigen Sieg sofort Spitzenausruestung
-- leisten koennen, sonst wuerde die neue gewichtete Auslosung einen sich selbst verstaerkenden
-- Kreislauf befeuern.
ALTER TABLE equipment_levels
    ADD COLUMN cost_credits INT NOT NULL DEFAULT 0;

UPDATE equipment_levels SET cost_credits = CASE quality_level
    WHEN 1 THEN 40
    WHEN 2 THEN 120
    WHEN 3 THEN 400
END;
