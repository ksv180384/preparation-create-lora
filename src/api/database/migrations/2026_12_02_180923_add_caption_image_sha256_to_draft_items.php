<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('draft_items', function (Blueprint $table) {
            $table->string('caption_image_sha256', 64)->nullable();
        });
        DB::statement(<<<'SQL'
            WITH images AS (
                SELECT i.id, a.sha256 AS current_sha,
                       CASE WHEN c.draft_item_id IS NOT NULL AND c.model_metadata->>'image_sha256' IS NOT NULL
                            THEN c.model_metadata->>'image_sha256'
                            WHEN a.created_at <= c.created_at OR (i.transform_spec IS NULL AND i.artifact_id IS NULL)
                            THEN a.sha256
                            ELSE COALESCE(c.model_metadata->>'image_sha256', n.sha256) END AS saved_sha
                FROM draft_items i
                JOIN caption_revisions c ON c.id = i.active_caption_id
                LEFT JOIN asset_outputs o ON o.asset_id = i.asset_id AND o.stage = 'normalize'
                LEFT JOIN studio_artifacts n ON n.id = o.artifact_id
                LEFT JOIN generation_runs g ON g.id::text = i.transform_spec->>'generation_run_id'
                     AND g.draft_item_id = i.id AND g.state = 'candidate_ready'
                LEFT JOIN studio_artifacts a ON a.id = COALESCE(i.artifact_id, g.artifact_id,
                     CASE WHEN i.transform_spec IS NULL THEN n.id END)
            )
            UPDATE draft_items i SET caption_image_sha256 = images.saved_sha,
                caption_review_state = CASE WHEN current_sha IS NULL THEN 'confirmed'
                                            WHEN current_sha = saved_sha THEN 'confirmed' ELSE 'stale' END,
                version = i.version + 1
            FROM images WHERE images.id = i.id
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('draft_items', function (Blueprint $table) {
            $table->dropColumn('caption_image_sha256');
        });
    }
};
