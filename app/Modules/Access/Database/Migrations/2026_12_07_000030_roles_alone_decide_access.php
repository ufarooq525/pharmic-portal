<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a person can do now comes from their role alone: create a role, tick what it can do, give it
 * to people. Extra permissions ticked on one person are gone (give that person a role that has them).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('user_permission');
    }

    public function down(): void
    {
        Schema::create('user_permission', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 40);
            $table->primary(['user_id', 'permission']);
        });
    }
};
