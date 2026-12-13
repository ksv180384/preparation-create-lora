<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('image_assets', function (Blueprint $table) {
            $table->jsonb('frame_crop')->nullable();
            $table->unsignedInteger('frame_crop_version')->default(0);
        });

        DB::statement(<<<'SQL'
            UPDATE image_assets AS a
            SET frame_crop = jsonb_build_object('source', p.plan->'source', 'target', p.plan->'canvas', 'rect', p.plan->'crop_px'),
                frame_crop_version = 1
            FROM (
                SELECT DISTINCT ON (asset_id) asset_id, transform_spec->'plan' AS plan
                FROM draft_items
                WHERE transform_spec->'plan'->>'kind' = 'crop_scale'
                ORDER BY asset_id, updated_at DESC, id DESC
            ) AS p WHERE p.asset_id = a.id
            SQL);
    }

    public function down(): void
    {
        Schema::table('image_assets', function (Blueprint $table) {
            $table->dropColumn(['frame_crop', 'frame_crop_version']);
        });
    }
};
