<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exports', function (Blueprint $t) {
            $t->unsignedBigInteger('bytes')->nullable();
            $t->string('error_code')->nullable();
            $t->foreignUuid('source_export_id')->nullable()->constrained('exports')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('exports', function (Blueprint $t) {
            $t->dropForeign(['source_export_id']);
            $t->dropColumn(['source_export_id', 'error_code', 'bytes']);
        });
    }
};
