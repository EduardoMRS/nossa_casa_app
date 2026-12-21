<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_profiles', 'permission_overrides')) {
            Schema::table('user_profiles', function (Blueprint $table): void {
                $table->json('permission_overrides')->nullable()->after('church_role_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_profiles', 'permission_overrides')) {
            Schema::table('user_profiles', function (Blueprint $table): void {
                $table->dropColumn('permission_overrides');
            });
        }
    }
};
