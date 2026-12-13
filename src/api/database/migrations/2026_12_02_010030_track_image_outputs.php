<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complete_receipts', fn (Blueprint $t) => $t->string('warning')->nullable());
        Schema::create('asset_outputs', function (Blueprint $t) {
            $t->foreignUuid('asset_id')->constrained('image_assets')->restrictOnDelete();
            $t->string('stage');
            $t->foreignUuid('item_id')->unique()->constrained('job_items')->restrictOnDelete();
            $t->foreignUuid('artifact_id')->nullable()->constrained('studio_artifacts')->restrictOnDelete();
            $t->string('warning')->nullable();
            $t->primary(['asset_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_outputs');
        Schema::table('complete_receipts', fn (Blueprint $t) => $t->dropColumn('warning'));
    }
};
