<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lm_circuit', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
            $t->unsignedInteger('failures')->default(0);
            $t->timestampTz('until')->nullable();
            $t->boolean('paused')->default(false);
        });
        DB::table('lm_circuit')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('lm_circuit');
    }
};
