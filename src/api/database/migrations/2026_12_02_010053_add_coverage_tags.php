<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('image_assets', fn (Blueprint $t) => $t->json('coverage_tags')->nullable());
    }

    public function down(): void
    {
        Schema::table('image_assets', fn (Blueprint $t) => $t->dropColumn('coverage_tags'));
    }
};
