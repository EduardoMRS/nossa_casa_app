<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('church_payment_gateways', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained('churches')->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('label', 120)->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('is_sandbox')->default(true);
            $table->text('credentials')->nullable();
            $table->json('supported_methods')->nullable();
            $table->timestamps();

            $table->unique(['church_id', 'provider']);
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained('churches')->cascadeOnDelete();
            $table->foreignUlid('gateway_id')->nullable()->constrained('church_payment_gateways')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('provider_reference', 160)->nullable()->index();
            $table->string('payable_type', 40);
            $table->ulid('payable_id');
            $table->string('method', 40)->default('pix');
            $table->string('currency', 8)->default('BRL');
            $table->decimal('gross_amount', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->string('status', 32)->default('pending');
            $table->text('checkout_url')->nullable();
            $table->text('pix_qr_code')->nullable();
            $table->text('boleto_url')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['payable_type', 'payable_id']);
            $table->index(['church_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('church_payment_gateways');
    }
};
