<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            WITH frames AS (
                SELECT i.id, i.asset_id, i.active_caption_id, i.version, d.base_revision_id,
                       i.transform_spec::jsonb->'plan'->'frame_rect' AS rect,
                       i.transform_spec::jsonb->'plan'->'canvas' AS canvas,
                       image.sha256, image.created_at AS prepared_at
                FROM draft_items i
                JOIN dataset_drafts d ON d.id = i.draft_id
                LEFT JOIN generation_runs g ON g.id::text = i.transform_spec->>'generation_run_id'
                    AND g.draft_item_id = i.id AND g.state = 'candidate_ready'
                    AND i.transform_spec->'plan'->>'protection_revision_id' IS NOT DISTINCT FROM i.protection_revision_id::text
                LEFT JOIN asset_outputs n ON i.transform_spec IS NULL AND n.asset_id = i.asset_id AND n.stage = 'normalize'
                JOIN studio_artifacts image ON image.id = COALESCE(i.artifact_id, g.artifact_id, n.artifact_id)
            ), candidates AS (
                SELECT f.*, source.id AS caption_id, source.created_at AS saved_at, source.source,
                       source.model_metadata::jsonb AS meta, a.base_caption_locked
                FROM frames f JOIN image_assets a ON a.id = f.asset_id
                JOIN caption_revisions source ON source.id = a.base_caption_revision_id
                LEFT JOIN caption_revisions old ON old.id = f.active_caption_id
                WHERE f.base_revision_id IS NULL AND old.draft_item_id IS NULL
                  AND f.active_caption_id IS DISTINCT FROM source.id AND source.text ~ '[^[:space:]]'
                  AND (old.id IS NULL OR source.created_at >= old.created_at)
            )
            UPDATE draft_items i
            SET active_caption_id = c.caption_id, caption_locked = c.base_caption_locked,
                caption_review_state = 'confirmed', caption_image_sha256 = c.sha256,
                version = i.version + 1, updated_at = CURRENT_TIMESTAMP
            FROM candidates c WHERE i.id = c.id AND i.version = c.version AND (
                c.meta->>'image_sha256' = c.sha256 OR (
                    c.prepared_at <= c.saved_at AND (
                        (c.source = 'manual' AND c.meta->>'image_sha256' IS NULL)
                        OR (c.source = 'generated' AND NOT jsonb_exists(c.meta, 'frame_item_id')
                            AND c.meta->'frame_crop'->'rect' = c.rect AND c.meta->'frame_crop'->'target' = c.canvas)
                    )
                    AND NOT EXISTS (SELECT 1 FROM frames other WHERE other.asset_id = c.asset_id
                        AND other.sha256 <> c.sha256 AND other.prepared_at <= c.saved_at
                        AND (c.source = 'manual' OR (other.rect = c.rect AND other.canvas = c.canvas)))
                )
            )
            SQL);
    }

    public function down(): void
    {
        // The adopted descriptions may already have been edited or published.
    }
};
