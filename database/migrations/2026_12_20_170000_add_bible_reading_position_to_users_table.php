<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'bible_reading_position')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->json('bible_reading_position')->nullable()->after('remember_token');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'bible_reading_position')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('bible_reading_position');
            });
        }
    }
};
