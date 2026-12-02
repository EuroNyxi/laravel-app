<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_configuration_id');
            $table->string('title')->nullable();
            $table->timestamps();

            $table->foreign('agent_configuration_id')
                ->references('id')
                ->on('agent_configurations')
                ->onDelete('cascade');

            $table->index(['agent_configuration_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chats');
    }
};
