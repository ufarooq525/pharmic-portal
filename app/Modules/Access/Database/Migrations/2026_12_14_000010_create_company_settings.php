<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The company's own details for letterheads and printouts (Setup, Company settings). One row.
 * Empty fields fall back to the COMPANY_* values in .env.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('ntn', 40)->nullable();
            $table->string('strn', 40)->nullable();
            // An uploaded logo on the private disk; null = the logo that ships with the app.
            $table->string('logo_path')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
