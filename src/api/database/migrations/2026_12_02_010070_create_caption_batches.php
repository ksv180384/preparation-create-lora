<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caption_batches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('collection_id')->constrained('collections');
            $t->string('state');
            $t->json('entries');
            $t->timestampTz('created_at');
            $t->timestampTz('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caption_batches');
    }
};
