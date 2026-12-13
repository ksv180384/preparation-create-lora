<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('image_assets', fn (Blueprint $table) => $table->foreignUuid('confirmed_protection_id')->nullable()->constrained('protection_revisions'));
    }

    public function down(): void
    {
        Schema::table('image_assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('confirmed_protection_id'));
    }
};
