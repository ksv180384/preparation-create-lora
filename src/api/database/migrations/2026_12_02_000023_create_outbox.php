<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->json('payload');
            $t->string('status')->default('pending');
            $t->integer('attempt_count')->default(0);
            $t->timestampTz('available_at');
            $t->uuid('delivery_token')->nullable();
            $t->timestampTz('published_at')->nullable();
            $t->timestampsTz();
            $t->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
    }
};
