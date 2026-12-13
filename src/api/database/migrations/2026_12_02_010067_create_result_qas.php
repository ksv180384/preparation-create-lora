<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_qas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('run_id')->unique()->constrained('generation_runs');
            $table->foreignUuid('artifact_id')->unique()->constrained('studio_artifacts');
            $table->foreignUuid('protection_revision_id')->constrained('protection_revisions');
            $table->char('sha256', 64);
            $table->string('algorithm');
            $table->boolean('integrity_passed');
            $table->json('checks');
            $table->json('signals');
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_qas');
    }
};
