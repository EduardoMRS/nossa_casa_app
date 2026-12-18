<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_instances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained()->cascadeOnDelete();
            $table->string('instance_name')->unique();
            $table->string('phone_number', 40)->nullable();
            $table->string('status', 32)->default('disconnected');
            $table->text('api_token')->nullable();
            $table->json('allowed_roles')->nullable();
            $table->text('qr_code')->nullable();
            $table->timestamp('last_connected_at')->nullable();
            $table->timestamps();

            $table->unique('church_id');
        });

        Schema::create('whatsapp_tickets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('whatsapp_instance_id')->constrained('whatsapp_instances')->cascadeOnDelete();
            $table->string('contact_phone', 40);
            $table->string('contact_name')->nullable();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('department_role', 40)->nullable();
            $table->string('status', 24)->default('open');
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['church_id', 'status', 'last_message_at']);
            $table->index(['whatsapp_instance_id', 'contact_phone']);
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('whatsapp_ticket_id')->constrained('whatsapp_tickets')->cascadeOnDelete();
            $table->string('external_id')->nullable();
            $table->string('direction', 24);
            $table->foreignUlid('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body')->nullable();
            $table->string('media_url', 2048)->nullable();
            $table->string('media_type', 40)->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index(['whatsapp_ticket_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_tickets');
        Schema::dropIfExists('whatsapp_instances');
    }
};
