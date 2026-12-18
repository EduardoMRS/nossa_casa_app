<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('live_restream_targets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('platform')->default('custom');
            $table->string('rtmp_url', 2048);
            $table->text('stream_key');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['church_id', 'is_active']);
        });

        Schema::create('live_stream_restream_target', function (Blueprint $table) {
            $table->foreignUlid('live_stream_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('live_restream_target_id')->constrained('live_restream_targets')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['live_stream_id', 'live_restream_target_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('live_stream_restream_target');
        Schema::dropIfExists('live_restream_targets');
    }
};
