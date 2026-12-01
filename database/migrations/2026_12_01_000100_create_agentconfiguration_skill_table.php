<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agentconfiguration_skill', function (Blueprint $table) {
            $table->uuid('agent_configuration_id');
            $table->string('skill_id');
            $table->timestamps();

            $table->primary(['agent_configuration_id', 'skill_id']);

            $table->foreign('agent_configuration_id')
                ->references('id')
                ->on('agent_configurations')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agentconfiguration_skill');
    }
};
