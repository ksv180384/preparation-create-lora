<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generation_reviews', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('qa_id')->unique()->constrained('result_qas');
            $t->foreignUuid('artifact_id')->constrained('studio_artifacts');
            $t->foreignUuid('owner_id')->constrained('owners');
            $t->string('decision');
            $t->text('reason')->nullable();
            $t->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generation_reviews');
    }
};
