<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('collection_id')->constrained()->restrictOnDelete();
            $t->timestampsTz();
        });
        Schema::create('import_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('batch_id')->constrained('import_batches')->restrictOnDelete();
            $t->uuid('upload_key');
            $t->string('relative_path', 1024);
            $t->unsignedBigInteger('bytes');
            $t->char('sha256', 64)->nullable();
            $t->string('status')->default('pending');
            $t->text('message')->nullable();
            $t->foreignUuid('asset_id')->nullable()->constrained('image_assets')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['batch_id', 'upload_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_items');
        Schema::dropIfExists('import_batches');
    }
};
