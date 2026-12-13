<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resource_leases', function (Blueprint $t) {
            $t->string('slot')->primary();
            $t->string('resource_class');
            $t->string('state')->default('free');
            $t->foreignUuid('attempt_id')->nullable()->unique()->constrained('job_attempts')->restrictOnDelete();
        });
        foreach (['cpu-1' => 'cpu', 'cpu-2' => 'cpu', 'gpu-1' => 'gpu'] as $slot => $class) {
            DB::table('resource_leases')->insert(['slot' => $slot, 'resource_class' => $class]);
        }
        Schema::create('collection_turns', function (Blueprint $t) {
            $t->foreignUuid('collection_id')->constrained()->restrictOnDelete();
            $t->string('resource_class');
            $t->bigInteger('last_turn');
            $t->primary(['collection_id', 'resource_class']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_turns');
        Schema::dropIfExists('resource_leases');
    }
};
