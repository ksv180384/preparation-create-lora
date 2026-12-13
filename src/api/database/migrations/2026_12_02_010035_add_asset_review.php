<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('image_assets', function (Blueprint $t) {
            $t->text('review_reason')->nullable();
            $t->string('technical_block_code')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('image_assets', fn (Blueprint $t) => $t->dropColumn(['review_reason', 'technical_block_code']));
    }
};
