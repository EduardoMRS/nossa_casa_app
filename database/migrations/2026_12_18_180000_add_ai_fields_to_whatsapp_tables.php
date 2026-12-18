<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_instances', function (Blueprint $table) {
            $table->boolean('ai_enabled')->default(false)->after('allowed_user_ids');
            $table->text('ai_guide')->nullable()->after('ai_enabled');
        });

        Schema::table('whatsapp_tickets', function (Blueprint $table) {
            $table->boolean('ai_paused')->default(false)->after('status');
            $table->boolean('human_requested')->default(false)->after('ai_paused');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_tickets', function (Blueprint $table) {
            $table->dropColumn(['ai_paused', 'human_requested']);
        });

        Schema::table('whatsapp_instances', function (Blueprint $table) {
            $table->dropColumn(['ai_enabled', 'ai_guide']);
        });
    }
};
