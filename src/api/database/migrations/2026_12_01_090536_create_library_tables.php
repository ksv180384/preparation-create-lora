<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->timestampsTz();
        });
        DB::table('owners')->insert(['id' => config('studio.owner_id'), 'name' => 'Локальный владелец', 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('collections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('image_kind')->default('mixed');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestampTz('archived_at')->nullable();
            $table->softDeletesTz();
            $table->timestampsTz();
            $table->index(['owner_id', 'deleted_at', 'archived_at']);
        });
        Schema::create('source_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('sha256', 64)->unique();
            $table->string('storage_key')->unique();
            $table->unsignedBigInteger('byte_size');
            $table->string('mime');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->json('original_metadata')->nullable();
            $table->timestampsTz();
        });
        Schema::create('image_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('collection_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('source_file_id')->constrained()->restrictOnDelete();
            $table->string('original_name');
            $table->text('relative_import_path')->nullable();
            $table->string('review_decision')->default('unreviewed');
            $table->unsignedBigInteger('version')->default(1);
            $table->softDeletesTz();
            $table->timestampsTz();
            $table->index(['collection_id', 'deleted_at']);
            $table->index('source_file_id');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE source_files ADD CHECK (sha256 ~ '^[0-9a-f]{64}$' AND byte_size >= 0 AND width > 0 AND height > 0)");
            DB::statement('ALTER TABLE collections ADD CHECK (version > 0)');
            DB::statement('ALTER TABLE image_assets ADD CHECK (version > 0)');
            DB::unprepared("CREATE OR REPLACE FUNCTION pcl_reject_mutation() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Immutable record in %', TG_TABLE_NAME; END; $$");
            DB::statement('CREATE TRIGGER immutable_original BEFORE UPDATE ON source_files FOR EACH ROW EXECUTE FUNCTION pcl_reject_mutation()');
        } else {
            DB::statement("CREATE TRIGGER immutable_original BEFORE UPDATE ON source_files BEGIN SELECT RAISE(ABORT, 'Immutable source file'); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('image_assets');
        Schema::dropIfExists('source_files');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('owners');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION pcl_reject_mutation()');
        }
    }
};
