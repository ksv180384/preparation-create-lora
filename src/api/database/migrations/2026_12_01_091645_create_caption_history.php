<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $triggers = $this->existingItemTriggers();
        Schema::table('draft_items', fn (Blueprint $t) => $t->unique(['id', 'asset_id']));
        Schema::create('caption_revisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('asset_id')->constrained('image_assets')->restrictOnDelete();
            $t->uuid('draft_item_id')->nullable();
            $t->foreign(['draft_item_id', 'asset_id'])->references(['id', 'asset_id'])->on('draft_items')->restrictOnDelete();
            $t->text('text');
            $t->enum('source', ['imported', 'manual', 'generated']);
            $t->unsignedBigInteger('based_on_version');
            $t->char('input_fingerprint', 64)->nullable();
            $t->json('model_metadata')->nullable();
            $t->timestampsTz();
            $t->unique(['id', 'asset_id']);
            $t->index(['asset_id', 'draft_item_id', 'created_at']);
        });
        Schema::create('caption_proposals', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('caption_revision_id')->unique()->constrained()->restrictOnDelete();
            $t->string('conflict_reason');
            $t->timestampsTz();
        });
        Schema::table('image_assets', function (Blueprint $t) {
            $t->uuid('base_caption_revision_id')->nullable();
            $t->boolean('base_caption_locked')->default(false);
            $t->foreign(['base_caption_revision_id', 'id'])->references(['id', 'asset_id'])->on('caption_revisions')->restrictOnDelete();
        });
        Schema::table('draft_items', function (Blueprint $t) {
            $t->uuid('active_caption_id')->nullable();
            $t->boolean('caption_locked')->default(false);
            $t->string('caption_review_state')->default('missing');
            $t->foreign(['active_caption_id', 'asset_id'])->references(['id', 'asset_id'])->on('caption_revisions')->restrictOnDelete();
        });
        Schema::table('dataset_revision_items', function (Blueprint $t) {
            $t->uuid('caption_revision_id')->nullable();
            $t->foreign(['caption_revision_id', 'asset_id'])->references(['id', 'asset_id'])->on('caption_revisions')->restrictOnDelete();
        });
        $this->restoreItemTriggers($triggers);
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE TRIGGER immutable_caption BEFORE UPDATE OR DELETE ON caption_revisions FOR EACH ROW EXECUTE FUNCTION pcl_reject_mutation()');
        } else {
            foreach (['UPDATE', 'DELETE'] as $event) {
                DB::statement("CREATE TRIGGER immutable_caption_$event BEFORE $event ON caption_revisions BEGIN SELECT RAISE(ABORT,'Immutable caption'); END");
            }
        }
    }

    /** SQLite пересоздаёт таблицы при добавлении составных внешних ключей. */
    private function existingItemTriggers(): array
    {
        if (DB::getDriverName() !== 'sqlite') {
            return [];
        }

        return DB::table('sqlite_master')->where('type', 'trigger')
            ->whereIn('tbl_name', ['draft_items', 'dataset_revision_items'])
            ->pluck('sql', 'name')->all();
    }

    private function restoreItemTriggers(array $triggers): void
    {
        foreach ($triggers as $name => $sql) {
            if (! DB::table('sqlite_master')->where('type', 'trigger')->where('name', $name)->exists()) {
                DB::unprepared($sql);
            }
        }
    }

    public function down(): void
    {
        $triggers = $this->existingItemTriggers();
        Schema::table('dataset_revision_items', function (Blueprint $t) {
            $t->dropForeign(['caption_revision_id', 'asset_id']);
            $t->dropColumn('caption_revision_id');
        });
        Schema::table('draft_items', function (Blueprint $t) {
            $t->dropForeign(['active_caption_id', 'asset_id']);
            $t->dropColumn(['active_caption_id', 'caption_locked', 'caption_review_state']);
        });
        Schema::table('image_assets', function (Blueprint $t) {
            $t->dropForeign(['base_caption_revision_id', 'id']);
            $t->dropColumn(['base_caption_revision_id', 'base_caption_locked']);
        });
        Schema::dropIfExists('caption_proposals');
        Schema::dropIfExists('caption_revisions');
        Schema::table('draft_items', fn (Blueprint $t) => $t->dropUnique(['id', 'asset_id']));
        $this->restoreItemTriggers($triggers);
    }
};
