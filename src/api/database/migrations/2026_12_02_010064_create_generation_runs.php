<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generation_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('collection_id')->constrained('collections');
            $t->foreignUuid('draft_item_id')->constrained('draft_items');
            $t->foreignUuid('job_id')->constrained('studio_jobs');
            $t->foreignUuid('attempt_id')->nullable()->constrained('job_attempts');
            $t->foreignUuid('artifact_id')->nullable()->constrained('studio_artifacts');
            $t->string('state');
            $t->string('base_url');
            $t->string('workflow_revision');
            $t->char('workflow_hash', 64);
            $t->char('plan_key', 64);
            $t->unsignedBigInteger('seed');
            $t->json('model_versions');
            $t->json('parameters');
            $t->uuid('external_id')->nullable();
            $t->boolean('cancel_requested')->default(false);
            $t->string('error')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestampsTz();
            $t->index(['draft_item_id', 'plan_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generation_runs');
    }
};
