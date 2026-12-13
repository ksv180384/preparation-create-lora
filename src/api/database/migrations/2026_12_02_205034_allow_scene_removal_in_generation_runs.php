<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generation_runs', function (Blueprint $table) {
            $table->uuid('draft_item_id')->nullable()->change();
            $table->foreignUuid('scene_asset_id')->nullable()->constrained('image_assets');
            $table->index(['scene_asset_id', 'plan_key']);
        });
        DB::statement('ALTER TABLE generation_runs ADD CONSTRAINT generation_target CHECK (num_nonnulls(draft_item_id, scene_asset_id) = 1)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE generation_runs DROP CONSTRAINT generation_target');
        Schema::table('generation_runs', function (Blueprint $table) {
            $table->uuid('draft_item_id')->nullable(false)->change();
            $table->dropConstrainedForeignId('scene_asset_id');
        });
    }
};
