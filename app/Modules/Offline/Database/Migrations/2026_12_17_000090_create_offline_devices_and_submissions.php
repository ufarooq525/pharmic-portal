<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('name', 60);
            $table->char('key_hash', 64)->unique();
            $table->string('status', 12)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::create('offline_submissions', function (Blueprint $table) {
            $table->uuid('draft_id')->primary();
            $table->foreignId('device_id')->constrained('offline_devices');
            $table->string('kind', 10);
            $table->string('account', 32);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('record_id');
            $table->string('reference');
            $table->timestamp('posted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_submissions');
        Schema::dropIfExists('offline_devices');
    }
};
