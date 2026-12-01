<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_servers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->string('transport', 10);
            $table->string('command')->nullable();
            $table->json('arguments')->nullable();
            $table->string('url')->nullable();
            $table->json('headers')->nullable();
            $table->json('env')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->index('is_enabled');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_servers');
    }
};
