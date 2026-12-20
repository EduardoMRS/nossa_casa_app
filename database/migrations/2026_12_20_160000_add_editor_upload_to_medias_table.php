<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('medias', 'editor_upload')) {
            Schema::table('medias', function (Blueprint $table): void {
                $table->boolean('editor_upload')->default(false)->index()->after('gallery');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('medias', 'editor_upload')) {
            Schema::table('medias', function (Blueprint $table): void {
                $table->dropColumn('editor_upload');
            });
        }
    }
};
