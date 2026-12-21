<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_instances', function (Blueprint $table) {
            $table->foreignUlid('church_id')->nullable()->change();
        });

        Schema::table('whatsapp_tickets', function (Blueprint $table) {
            $table->foreignUlid('church_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep nullable for portal support instances
    }
};
