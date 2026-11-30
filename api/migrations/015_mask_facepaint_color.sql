-- Farbauswahl für die Bemalung (nur Bemalung, Hörner bleiben in der festen Holzfarbe) - liegt in
-- derselben Zeile wie Position/Drehung/Größe (Migration 014), da es konzeptionell genauso "wie
-- sieht diese Variante für diesen Spieler aus" ist. NULL = Standardfarbe (siehe
-- MASK_FACEPAINT_DEFAULT_COLOR in app.js).
ALTER TABLE player_mask_transforms
    ADD COLUMN color VARCHAR(7) NULL;
