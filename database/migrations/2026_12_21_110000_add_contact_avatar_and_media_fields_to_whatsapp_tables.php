<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_tickets', function (Blueprint $table) {
            $table->string('contact_avatar_url', 500)->nullable()->after('contact_name');
            $table->string('last_message_preview', 255)->nullable()->after('unread_count');
        });

        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->string('media_mime', 120)->nullable()->after('media_type');
            $table->string('media_filename', 255)->nullable()->after('media_mime');
            $table->json('buttons')->nullable()->after('media_filename');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropColumn(['media_mime', 'media_filename', 'buttons']);
        });

        Schema::table('whatsapp_tickets', function (Blueprint $table) {
            $table->dropColumn(['contact_avatar_url', 'last_message_preview']);
        });
    }
};
