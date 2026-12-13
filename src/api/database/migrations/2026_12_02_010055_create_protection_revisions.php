<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mask_artifacts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->char('sha256', 64)->unique();
            $t->string('storage_key');
            $t->unsignedBigInteger('bytes');
            $t->timestampTz('created_at');
        });
        Schema::create('protection_revisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('asset_id')->constrained('image_assets');
            $t->uuid('parent_revision_id')->nullable();
            $t->foreignUuid('mask_artifact_id')->constrained('mask_artifacts');
            $t->char('source_hash', 64);
            $t->unsignedInteger('normalized_width');
            $t->unsignedInteger('normalized_height');
            $t->json('bounds');
            $t->decimal('margin', 6, 5);
            $t->string('model')->nullable();
            $t->string('model_version')->nullable();
            $t->decimal('confidence', 6, 5)->nullable();
            $t->uuid('manual_author')->nullable();
            $t->string('review_state');
            $t->timestampTz('created_at');
            $t->index(['asset_id', 'created_at']);
        });
        Schema::table('protection_revisions', fn (Blueprint $t) => $t->foreign('parent_revision_id')->references('id')->on('protection_revisions'));
        Schema::table('image_assets', fn (Blueprint $t) => $t->foreignUuid('active_protection_id')->nullable()->constrained('protection_revisions'));
        Schema::table('draft_items', function (Blueprint $t) {
            $t->foreignUuid('protection_revision_id')->nullable()->constrained('protection_revisions');
            $t->string('qa_state')->default('not_run');
        });
        foreach (['mask_artifacts', 'protection_revisions'] as $name) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("CREATE TRIGGER immutable_$name BEFORE UPDATE OR DELETE ON $name FOR EACH ROW EXECUTE FUNCTION pcl_reject_mutation()");
            } else {
                foreach (['UPDATE', 'DELETE'] as $event) {
                    DB::statement("CREATE TRIGGER immutable_{$name}_$event BEFORE $event ON $name BEGIN SELECT RAISE(ABORT,'immutable'); END");
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('draft_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('protection_revision_id');
            $t->dropColumn('qa_state');
        });
        Schema::table('image_assets', fn (Blueprint $t) => $t->dropConstrainedForeignId('active_protection_id'));
        Schema::dropIfExists('protection_revisions');
        Schema::dropIfExists('mask_artifacts');
    }
};
