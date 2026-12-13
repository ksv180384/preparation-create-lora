<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complete_receipts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('attempt_id')->unique()->constrained('job_attempts')->restrictOnDelete();
            $t->string('request_key');
            $t->char('request_hash', 64);
            $t->char('input_fingerprint', 64);
            $t->string('filename');
            $t->char('sha256', 64);
            $t->bigInteger('bytes');
            $t->timestampsTz();
        });
        Schema::create('studio_artifacts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('receipt_id')->unique()->constrained('complete_receipts')->restrictOnDelete();
            $t->foreignUuid('collection_id')->constrained()->restrictOnDelete();
            $t->string('storage_key')->unique();
            $t->char('sha256', 64);
            $t->bigInteger('bytes');
            $t->string('mime');
            $t->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_artifacts');
        Schema::dropIfExists('complete_receipts');
    }
};
