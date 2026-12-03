-- Kleiderschrank: persoenliche Ausruestung bekommt einen "angezogen"-Begriff. Vor dieser
-- Migration zaehlte jede besessene player_equipment-Zeile gleichzeitig fuers Avatar-Bild
-- (bestMaskeQuality()/equipmentHasKind() in app.js nahmen MAX/ANY ueber ALLE eigenen Zeilen) -
-- ein Solospieler mit mehreren gebastelten Masken hatte keine Moeglichkeit zu waehlen, welche
-- "getragen" wird. is_equipped ist rein kosmetisch (personalCraft() liefert ohnehin immer
-- Qualitaet 1) - KEINE der bestehenden Eignungspruefungen (hasOwnMaskeAndFell(), ownMaskeQuality(),
-- Solo-Lauf-/Vereinsgruendungs-Gates) liest diese Spalte, die bleiben bewusst ANY-owned.
--
-- Exklusivitaet ("hoechstens eine angezogene Zeile pro (player_id, equipment_type_id)") wird
-- NICHT per DB-Constraint erzwungen (ein filtered/partial UNIQUE INDEX ist auf MariaDB nicht
-- portabel garantiert verfuegbar), sondern transaktional in GameEngine::setPersonalEquipped().
ALTER TABLE player_equipment
    ADD COLUMN is_equipped TINYINT(1) NOT NULL DEFAULT 0;

-- Backfill: ohne dies wuerden alle BESTEHENDEN Spieler beim naechsten state()-Aufruf ihr
-- Avatar-Bild verlieren (Maske/Fell verschwinden), weil ab jetzt nur is_equipped=1 fuers Avatar
-- zaehlt. Multi-Table-UPDATE mit abgeleiteter Tabelle (kein Subquery direkt auf
-- player_equipment - trifft sonst MySQL/MariaDB-Fehler 1093). Die zuerst gebastelte/gekaufte
-- Zeile je (player_id, equipment_type_id) gilt als angezogen (MIN(id)) - einfachste,
-- deterministische, rein kosmetische Heuristik.
UPDATE player_equipment pe
JOIN (
    SELECT MIN(id) AS id FROM player_equipment GROUP BY player_id, equipment_type_id
) first_of_kind ON first_of_kind.id = pe.id
SET pe.is_equipped = 1;
