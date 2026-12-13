<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_jobs', function (Blueprint $t) {
            $t->uuid('id');
            $t->primary('id');
            $t->foreignUuid('collection_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('parent_id')->nullable()->constrained('studio_jobs')->restrictOnDelete();
            $t->string('status')->default('queued');
            $t->string('control')->default('run');
            $t->integer('total_items');
            $t->integer('version')->default(1);
            $t->timestampsTz();
        });
        Schema::create('job_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('job_id')->constrained('studio_jobs')->restrictOnDelete();
            $t->string('stage');
            $t->string('resource_class');
            $t->string('status')->default('queued');
            $t->json('inputs');
            $t->char('input_fingerprint', 64);
            $t->integer('sequence');
            $t->integer('priority')->default(0);
            $t->integer('attempt_count')->default(0);
            $t->timestampTz('available_at')->nullable();
            $t->timestampsTz();
            $t->unique(['job_id', 'sequence']);
            $t->index(['status', 'available_at']);
        });
        Schema::create('job_attempts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('item_id')->constrained('job_items')->restrictOnDelete();
            $t->integer('number');
            $t->string('worker_id');
            $t->char('token_hash', 64);
            $t->string('status')->default('running');
            $t->string('failure_code')->nullable();
            $t->timestampTz('lease_expires_at');
            $t->timestampsTz();
            $t->unique(['item_id', 'number']);
            $t->index(['status', 'lease_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_attempts');
        Schema::dropIfExists('job_items');
        Schema::dropIfExists('studio_jobs');
    }
};
