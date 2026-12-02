<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->uuid('chat_id')->nullable()->after('id');
            $table->unsignedBigInteger('seq')->nullable()->after('role');
            $table->index('chat_id');
        });

        // Data migration: existing messages become one imported chat per agent.
        $agentIds = DB::table('chat_messages')
            ->distinct()
            ->pluck('agent_configuration_id');

        foreach ($agentIds as $agentId) {
            $chatId = (string) Str::uuid();

            DB::table('chats')->insert([
                'id' => $chatId,
                'agent_configuration_id' => $agentId,
                'title' => 'Imported conversation',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $seq = 0;
            $messages = DB::table('chat_messages')
                ->where('agent_configuration_id', $agentId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            foreach ($messages as $message) {
                DB::table('chat_messages')
                    ->where('id', $message->id)
                    ->update(['chat_id' => $chatId, 'seq' => ++$seq]);
            }
        }

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropForeign(['agent_configuration_id']);
            $table->dropIndex(['agent_configuration_id', 'created_at']);
            $table->dropColumn('agent_configuration_id');
            $table->uuid('chat_id')->nullable(false)->change();
            $table->unsignedBigInteger('seq')->nullable(false)->change();
            $table->foreign('chat_id')->references('id')->on('chats')->onDelete('cascade');
            $table->index(['chat_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropForeign(['chat_id']);
            $table->dropIndex(['chat_id', 'seq']);
            $table->dropIndex('chat_id');
            $table->dropColumn(['chat_id', 'seq']);
            $table->uuid('agent_configuration_id')->nullable()->after('id');
            $table->foreign('agent_configuration_id')
                ->references('id')
                ->on('agent_configurations')
                ->onDelete('cascade');
            $table->index(['agent_configuration_id', 'created_at']);
        });

        // Note: the chat association is not restored; the chats table itself is
        // dropped by the create_chats_table migration's down() method.
    }
};
