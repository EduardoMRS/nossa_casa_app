<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained('churches')->cascadeOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 64);
            $table->string('description', 255)->nullable();
            $table->string('scope', 24)->default('both');
            $table->string('discount_type', 24)->default('percentage');
            $table->decimal('discount_value', 10, 2)->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_user')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['church_id', 'code']);
            $table->index(['church_id', 'is_active']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignUlid('church_id')->constrained('churches')->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_document', 64)->nullable();
            $table->string('redeemable_type', 40);
            $table->ulid('redeemable_id');
            $table->decimal('original_amount', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('final_amount', 12, 2)->default(0);
            $table->decimal('discount_percentage_effective', 5, 2)->default(0);
            $table->boolean('is_full_exemption')->default(false);
            $table->timestamp('redeemed_at');
            $table->timestamps();

            $table->index(['coupon_id', 'user_id']);
            $table->index(['coupon_id', 'customer_document']);
            $table->index(['redeemable_type', 'redeemable_id']);
        });

        Schema::create('store_products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained('churches')->cascadeOnDelete();
            $table->foreignUlid('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name', 160);
            $table->string('slug', 180);
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            $table->decimal('promotional_price', 12, 2)->nullable();
            $table->boolean('promotion_active')->default(false);
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unsignedInteger('max_per_document')->nullable();
            $table->json('variants')->nullable();
            $table->json('images')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['church_id', 'slug']);
            $table->index(['church_id', 'is_active']);
        });

        Schema::create('store_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained('churches')->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->string('order_number', 40)->unique();
            $table->string('customer_name', 160);
            $table->string('customer_email', 160);
            $table->string('customer_phone', 40)->nullable();
            $table->string('customer_document', 64)->nullable();
            $table->string('status', 32)->default('reserved');
            $table->decimal('subtotal_amount', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->boolean('is_full_exemption')->default(false);
            $table->json('discount_summary')->nullable();
            $table->string('payment_provider', 40)->nullable();
            $table->string('payment_method', 40)->nullable();
            $table->timestamp('reservation_expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['church_id', 'status']);
            $table->index(['church_id', 'customer_document']);
        });

        Schema::create('store_order_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('store_orders')->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained('store_products')->cascadeOnDelete();
            $table->string('product_name', 160);
            $table->string('variant_label', 120)->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('total_price', 12, 2);
            $table->timestamps();
        });

        Schema::create('store_stock_reservations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained('churches')->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained('store_products')->cascadeOnDelete();
            $table->foreignUlid('order_id')->constrained('store_orders')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 24)->default('active');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['product_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_stock_reservations');
        Schema::dropIfExists('store_order_items');
        Schema::dropIfExists('store_orders');
        Schema::dropIfExists('store_products');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
