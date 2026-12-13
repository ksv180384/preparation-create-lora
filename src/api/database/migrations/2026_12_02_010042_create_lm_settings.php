<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lm_settings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('owner_id')->constrained('owners');
            $t->unsignedInteger('version');
            $t->text('base_url');
            $t->text('native_url')->nullable();
            $t->text('secret')->nullable();
            $t->string('model');
            $t->unsignedInteger('timeout');
            $t->timestampsTz();
            $t->unique(['owner_id', 'version']);
        });
        Schema::create('lm_results', function (Blueprint $t) {
            $t->foreignUuid('attempt_id')->primary()->constrained('job_attempts');
            $t->foreignUuid('item_id')->unique()->constrained('job_items');
            $t->json('result');
            $t->text('private_response')->nullable();
            $t->char('request_hash', 64);
            $t->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lm_results');
        Schema::dropIfExists('lm_settings');
    }
};
