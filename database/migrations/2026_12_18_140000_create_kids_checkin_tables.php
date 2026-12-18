<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kids_children', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('birth_date')->nullable();
            $table->text('allergies')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['church_id', 'is_active']);
        });

        Schema::create('kids_guardians', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('phone', 40)->nullable();
            $table->string('relationship', 60)->nullable();
            $table->timestamps();

            $table->index('church_id');
        });

        Schema::create('kids_child_guardian', function (Blueprint $table) {
            $table->foreignUlid('kids_child_id')->constrained('kids_children')->cascadeOnDelete();
            $table->foreignUlid('kids_guardian_id')->constrained('kids_guardians')->cascadeOnDelete();
            $table->boolean('is_authorized_pickup')->default(true);
            $table->timestamps();

            $table->primary(['kids_child_id', 'kids_guardian_id']);
        });

        Schema::create('face_profiles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 32);
            $table->ulid('subject_id');
            $table->string('display_name');
            $table->text('descriptor');
            $table->string('photo_path')->nullable();
            $table->timestamp('consent_given_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id']);
            $table->index(['church_id', 'subject_type', 'is_active']);
        });

        Schema::create('kids_checkins', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('church_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('kids_child_id')->constrained('kids_children')->cascadeOnDelete();
            $table->string('room_name', 120)->nullable();
            $table->foreignUlid('checkin_guardian_id')->nullable()->constrained('kids_guardians')->nullOnDelete();
            $table->foreignUlid('expected_pickup_guardian_id')->nullable()->constrained('kids_guardians')->nullOnDelete();
            $table->foreignUlid('actual_pickup_guardian_id')->nullable()->constrained('kids_guardians')->nullOnDelete();
            $table->foreignUlid('checked_in_by_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('checked_out_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pickup_code', 12);
            $table->string('checkin_method', 20)->default('manual');
            $table->string('checkout_method', 20)->nullable();
            $table->timestamp('checked_in_at');
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamps();

            $table->index(['church_id', 'checked_out_at']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->boolean('facial_checkin_enabled')->default(false);
        });

        Schema::table('classrooms', function (Blueprint $table) {
            $table->boolean('facial_checkin_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropColumn('facial_checkin_enabled');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('facial_checkin_enabled');
        });

        Schema::dropIfExists('kids_checkins');
        Schema::dropIfExists('face_profiles');
        Schema::dropIfExists('kids_child_guardian');
        Schema::dropIfExists('kids_guardians');
        Schema::dropIfExists('kids_children');
    }
};
