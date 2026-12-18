<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_instances', function (Blueprint $table) {
            $table->dropForeign(['church_id']);
            $table->dropUnique(['church_id']);
            $table->index('church_id');
            $table->foreign('church_id')->references('id')->on('churches')->cascadeOnDelete();
            $table->string('label', 120)->nullable()->after('instance_name');
            $table->json('allowed_user_ids')->nullable()->after('allowed_roles');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_instances', function (Blueprint $table) {
            $table->dropForeign(['church_id']);
            $table->dropColumn(['label', 'allowed_user_ids']);
            $table->dropIndex(['church_id']);
            $table->unique('church_id');
            $table->foreign('church_id')->references('id')->on('churches')->cascadeOnDelete();
        });
    }
};
