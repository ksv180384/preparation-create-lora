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
            $table->unique(['id', 'collection_id']);
            $table->unique(['id', 'source_file_id']);
        });
        Schema::create('artifacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('storage_key')->unique();
            $table->char('sha256', 64)->index();
            $table->unsignedBigInteger('byte_size');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->char('input_fingerprint', 64);
            $table->timestampsTz();
        });
        Schema::create('dataset_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('collection_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('goal')->nullable();
            $table->string('trigger')->nullable();
            $table->string('profile_id')->nullable();
            $table->string('profile_revision')->nullable();
            $table->json('settings_snapshot');
            $table->unsignedBigInteger('version')->default(1);
            $table->uuid('base_revision_id')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'collection_id']);
        });
        Schema::create('draft_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('collection_id');
            $table->uuid('draft_id');
            $table->uuid('asset_id');
            $table->boolean('included')->default(true);
            $table->boolean('pinned')->default(false);
            $table->json('transform_spec')->nullable();
            $table->foreignUuid('artifact_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique(['draft_id', 'asset_id']);
            $table->foreign(['draft_id', 'collection_id'])->references(['id', 'collection_id'])->on('dataset_drafts')->restrictOnDelete();
            $table->foreign(['asset_id', 'collection_id'])->references(['id', 'collection_id'])->on('image_assets')->restrictOnDelete();
        });
        Schema::create('dataset_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('draft_id');
            $table->uuid('collection_id');
            $table->unsignedBigInteger('draft_version');
            $table->unsignedInteger('revision_number');
            $table->json('frozen_settings');
            $table->char('manifest_hash', 64);
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['draft_id', 'collection_id'])->references(['id', 'collection_id'])->on('dataset_drafts')->restrictOnDelete();
            $table->unique(['draft_id', 'revision_number']);
            $table->unique(['id', 'collection_id']);
            $table->unique(['id', 'published_at']);
        });
        Schema::table('dataset_drafts', function (Blueprint $table) {
            $table->foreign(['base_revision_id', 'collection_id'])->references(['id', 'collection_id'])->on('dataset_revisions')->restrictOnDelete();
        });
        Schema::create('dataset_revision_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('revision_id');
            $table->uuid('collection_id');
            $table->uuid('asset_id');
            $table->foreignUuid('source_file_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('artifact_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('export_basename');
            $table->json('hashes');
            $table->timestampsTz();
            $table->foreign(['revision_id', 'collection_id'])->references(['id', 'collection_id'])->on('dataset_revisions')->restrictOnDelete();
            $table->foreign(['asset_id', 'collection_id'])->references(['id', 'collection_id'])->on('image_assets')->restrictOnDelete();
            $table->foreign(['asset_id', 'source_file_id'])->references(['id', 'source_file_id'])->on('image_assets')->restrictOnDelete();
            $table->unique(['revision_id', 'export_basename']);
            $table->unique(['revision_id', 'asset_id']);
        });
        Schema::create('exports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('revision_id');
            $table->timestampTz('revision_published_at');
            $table->string('root_id');
            $table->text('relative_path');
            $table->string('format');
            $table->string('status')->default('pending');
            $table->char('manifest_hash', 64);
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->foreign(['revision_id', 'revision_published_at'])->references(['id', 'published_at'])->on('dataset_revisions')->restrictOnDelete();
        });
        $this->trackDraftChanges();
        $this->protectSnapshots();
    }

    private function trackDraftChanges(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION pcl_touch_draft() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP IN ('UPDATE', 'DELETE') THEN
                        UPDATE dataset_drafts SET version = version + 1, updated_at = CURRENT_TIMESTAMP WHERE id = OLD.draft_id;
                    END IF;
                    IF TG_OP = 'INSERT' OR (TG_OP = 'UPDATE' AND NEW.draft_id <> OLD.draft_id) THEN
                        UPDATE dataset_drafts SET version = version + 1, updated_at = CURRENT_TIMESTAMP WHERE id = NEW.draft_id;
                    END IF;
                    RETURN NULL;
                END; $$
                SQL);
            DB::statement('CREATE TRIGGER touch_draft AFTER INSERT OR UPDATE OR DELETE ON draft_items FOR EACH ROW EXECUTE FUNCTION pcl_touch_draft()');

            return;
        }

        foreach (['INSERT' => 'NEW.draft_id', 'UPDATE' => 'OLD.draft_id, NEW.draft_id', 'DELETE' => 'OLD.draft_id'] as $event => $ids) {
            DB::statement("CREATE TRIGGER touch_draft_$event AFTER $event ON draft_items BEGIN UPDATE dataset_drafts SET version=version+1, updated_at=CURRENT_TIMESTAMP WHERE id IN ($ids); END");
        }
    }

    private function protectSnapshots(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE TRIGGER immutable_artifact BEFORE UPDATE ON artifacts FOR EACH ROW EXECUTE FUNCTION pcl_reject_mutation()');
            DB::statement('CREATE TRIGGER sealed_revision BEFORE UPDATE OR DELETE ON dataset_revisions FOR EACH ROW WHEN (OLD.published_at IS NOT NULL) EXECUTE FUNCTION pcl_reject_mutation()');
            DB::statement('CREATE TRIGGER immutable_item BEFORE UPDATE OR DELETE ON dataset_revision_items FOR EACH ROW EXECUTE FUNCTION pcl_reject_mutation()');
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION pcl_check_open_revision() RETURNS trigger LANGUAGE plpgsql AS $$
                DECLARE sealed_at timestamptz;
                BEGIN
                    SELECT published_at INTO STRICT sealed_at FROM dataset_revisions WHERE id = NEW.revision_id FOR UPDATE;
                    IF sealed_at IS NOT NULL THEN RAISE EXCEPTION 'Revision is already published'; END IF;
                    RETURN NEW;
                END; $$
                SQL);
            DB::statement('CREATE TRIGGER open_revision BEFORE INSERT ON dataset_revision_items FOR EACH ROW EXECUTE FUNCTION pcl_check_open_revision()');

            return;
        }
        foreach (['UPDATE', 'DELETE'] as $event) {
            DB::statement("CREATE TRIGGER sealed_revision_$event BEFORE $event ON dataset_revisions WHEN OLD.published_at IS NOT NULL BEGIN SELECT RAISE(ABORT,'Published revision'); END");
            DB::statement("CREATE TRIGGER immutable_item_$event BEFORE $event ON dataset_revision_items BEGIN SELECT RAISE(ABORT,'Immutable item'); END");
        }
        DB::statement("CREATE TRIGGER immutable_artifact BEFORE UPDATE ON artifacts BEGIN SELECT RAISE(ABORT,'Immutable artifact'); END");
        DB::statement("CREATE TRIGGER open_revision BEFORE INSERT ON dataset_revision_items WHEN (SELECT published_at FROM dataset_revisions WHERE id=NEW.revision_id) IS NOT NULL BEGIN SELECT RAISE(ABORT,'Published revision'); END");
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
        Schema::dropIfExists('dataset_revision_items');
        Schema::dropIfExists('draft_items');
        Schema::table('dataset_drafts', fn (Blueprint $table) => $table->dropForeign(['base_revision_id', 'collection_id']));
        Schema::dropIfExists('dataset_revisions');
        Schema::dropIfExists('dataset_drafts');
        Schema::dropIfExists('artifacts');
        Schema::table('image_assets', function (Blueprint $table) {
            $table->dropUnique(['id', 'collection_id']);
            $table->dropUnique(['id', 'source_file_id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION pcl_check_open_revision()');
            DB::statement('DROP FUNCTION IF EXISTS pcl_touch_draft()');
        }
    }
};
