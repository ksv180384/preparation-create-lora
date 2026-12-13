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
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE image_assets IN SHARE ROW EXCLUSIVE MODE');
        }
        Schema::create('archived_source_ratings', function (Blueprint $table) {
            $table->foreignUuid('asset_id')->primary()->constrained('image_assets')->cascadeOnDelete();
            $table->string('decision');
            $table->text('reason')->nullable();
        });
        DB::table('archived_source_ratings')->insertUsing(
            ['asset_id', 'decision', 'reason'],
            DB::table('image_assets')->select('id', 'review_decision', 'review_reason')
                ->where('review_decision', '!=', 'unreviewed')->orWhereNotNull('review_reason'),
        );
        Schema::table('image_assets', fn (Blueprint $table) => $table->dropColumn(['review_decision', 'review_reason']));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('image_assets', function (Blueprint $table) {
            $table->string('review_decision')->default('unreviewed');
            $table->text('review_reason')->nullable();
        });
        DB::statement('UPDATE image_assets AS asset SET review_decision = rating.decision, review_reason = rating.reason
            FROM archived_source_ratings AS rating WHERE rating.asset_id = asset.id');
        Schema::dropIfExists('archived_source_ratings');
    }
};
