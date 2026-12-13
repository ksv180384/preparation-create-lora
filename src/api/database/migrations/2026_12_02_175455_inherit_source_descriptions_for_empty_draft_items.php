<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE draft_items AS item
               SET active_caption_id = source.id,
                   caption_locked = asset.base_caption_locked,
                   caption_review_state = CASE WHEN item.transform_spec IS NULL AND item.artifact_id IS NULL AND item.qa_state <> 'stale'
                                               THEN 'confirmed' ELSE 'needs_review' END,
                   version = item.version + 1,
                   updated_at = CURRENT_TIMESTAMP
              FROM image_assets AS asset
              JOIN caption_revisions AS source ON source.id = asset.base_caption_revision_id
             WHERE item.asset_id = asset.id AND source.text ~ '[^[:space:]]'
               AND (item.active_caption_id IS NULL OR EXISTS (
                    SELECT 1 FROM caption_revisions AS previous
                     WHERE previous.id = item.active_caption_id AND previous.draft_item_id IS NULL
                       AND previous.text !~ '[^[:space:]]'
               ))
            SQL);
    }

    public function down(): void
    {
        // Keep descriptions that an editor may already have reviewed or published.
    }
};
