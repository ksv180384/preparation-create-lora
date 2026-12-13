<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_analyses', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('asset_id')->constrained('image_assets');
            $t->string('stage');
            $t->string('algorithm');
            $t->char('fingerprint', 64);
            $t->foreignUuid('attempt_id')->unique()->constrained('job_attempts');
            $t->char('receipt_hash', 64);
            $t->json('result');
            $t->timestampTz('created_at');
            $t->unique(['asset_id', 'stage', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_analyses');
    }
};
