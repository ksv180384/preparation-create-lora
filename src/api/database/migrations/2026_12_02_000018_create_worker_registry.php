<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_workers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->json('stages');
            $t->timestampTz('last_seen_at');
        });
        Schema::create('scheduler_gates', function (Blueprint $t) {
            $t->integer('id')->primary();
        });
        DB::table('scheduler_gates')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduler_gates');
        Schema::dropIfExists('studio_workers');
    }
};
