<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dataset_revision_removals', function (Blueprint $table) {
            $table->foreignUuid('revision_id')->primary()->constrained('dataset_revisions');
            $table->timestampTz('removed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dataset_revision_removals');
    }
};
