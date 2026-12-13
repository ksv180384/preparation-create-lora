<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comfy_settings', function (Blueprint $t) {
            $t->uuid('owner_id')->primary();
            $t->string('base_url');
            $t->unsignedInteger('version');
            $t->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comfy_settings');
    }
};
