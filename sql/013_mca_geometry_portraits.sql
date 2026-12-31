-- Retain legacy 8x8 portraits; geometry portraits are canonical 32x32 RGBA.
ALTER TABLE ex_npc_portraits ALTER COLUMN rgb_hex DROP NOT NULL;
ALTER TABLE ex_npc_portraits ADD COLUMN rgba_hex text;
ALTER TABLE ex_npc_portraits ADD CONSTRAINT ex_npc_portraits_one_format
CHECK ((rgb_hex IS NOT NULL) <> (rgba_hex IS NOT NULL));
ALTER TABLE ex_npc_portraits ADD CONSTRAINT ex_npc_portraits_geometry_size
CHECK (rgba_hex IS NULL OR (char_length(rgba_hex) = 8192 AND rgba_hex ~ '^[0-9a-f]+$'));
