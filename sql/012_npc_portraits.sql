-- Only game-owned, fixed-size MCA head preview pixels. No uploaded image blobs,
-- player screenshots, user-defined paths or URL fields.
-- A portrait disappears if the corresponding NPC bio is deleted.
CREATE TABLE IF NOT EXISTS ex_npc_portraits (
    npc_id text PRIMARY KEY REFERENCES ex_npc_bios(npc_id) ON DELETE CASCADE
        CHECK (npc_id ~ '^v-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$'),
    rgb_hex text NOT NULL CHECK (char_length(rgb_hex) = 384 AND rgb_hex ~ '^[0-9a-f]+$'),
    updated_at timestamptz NOT NULL DEFAULT now()
);
