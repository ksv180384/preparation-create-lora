<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studio_artifacts', fn (Blueprint $table) => $table->timestampTz('discarded_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('studio_artifacts', fn (Blueprint $table) => $table->dropColumn('discarded_at'));
    }
};
