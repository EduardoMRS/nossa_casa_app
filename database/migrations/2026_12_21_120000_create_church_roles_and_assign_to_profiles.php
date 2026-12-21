<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('church_roles')) {
            Schema::create('church_roles', function (Blueprint $table): void {
                $table->ulid('id')->primary();
                $table->foreignUlid('church_id')->constrained('churches')->cascadeOnDelete();
                $table->string('slug', 80);
                $table->string('name', 120);
                $table->string('description', 500)->nullable();
                $table->string('base_role', 40)->default('leader');
                $table->boolean('is_system_default')->default(false);
                $table->json('permissions');
                $table->timestamps();

                $table->unique(['church_id', 'slug'], 'church_roles_church_slug_unique');
                $table->index(['church_id', 'is_system_default'], 'church_roles_church_default_idx');
            });
        }

        if (! Schema::hasColumn('user_profiles', 'church_role_id')) {
            Schema::table('user_profiles', function (Blueprint $table): void {
                $table->foreignUlid('church_role_id')
                    ->nullable()
                    ->after('church_id')
                    ->constrained('church_roles')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_profiles', 'church_role_id')) {
            Schema::table('user_profiles', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('church_role_id');
            });
        }

        Schema::dropIfExists('church_roles');
    }
};
