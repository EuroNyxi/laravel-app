<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installed_skills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('skill_id')->unique();
            $table->string('source', 20);
            $table->string('version', 32);
            $table->text('secrets')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installed_skills');
    }
};
