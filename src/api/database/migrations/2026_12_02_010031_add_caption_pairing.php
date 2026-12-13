<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_items', function (Blueprint $t) {
            $t->char('pair_key', 64)->nullable();
            $t->text('caption_text')->nullable();
            $t->index(['batch_id', 'pair_key']);
        });
    }

    public function down(): void
    {
        Schema::table('import_items', function (Blueprint $t) {
            $t->dropIndex(['batch_id', 'pair_key']);
            $t->dropColumn(['pair_key', 'caption_text']);
        });
    }
};
