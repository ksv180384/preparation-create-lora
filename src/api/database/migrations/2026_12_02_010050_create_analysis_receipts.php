<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analysis_receipts', function (Blueprint $table) {
            $table->foreignUuid('attempt_id')->primary()->constrained('job_attempts');
            $table->char('receipt_hash', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analysis_receipts');
    }
};
