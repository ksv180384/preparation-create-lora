<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_review_events', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('asset_id')->constrained('image_assets');
            $t->uuid('actor');
            $t->unsignedInteger('corrected_count')->nullable();
            $t->text('reason');
            $t->boolean('undo');
            $t->timestampTz('created_at');
            $t->index(['asset_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_review_events');
    }
};
