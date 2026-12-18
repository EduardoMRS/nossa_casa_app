<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->string('kind', 24)->default('form')->index();
            $table->unsignedSmallInteger('passing_score')->nullable();
            $table->boolean('show_correct_answers')->default(true);
            $table->foreignUlid('classroom_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('form_responses', function (Blueprint $table) {
            $table->decimal('score', 8, 2)->nullable();
            $table->decimal('max_score', 8, 2)->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->json('grading_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('form_responses', function (Blueprint $table) {
            $table->dropColumn(['score', 'max_score', 'percentage', 'passed', 'grading_details']);
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('classroom_id');
            $table->dropColumn(['kind', 'passing_score', 'show_correct_answers']);
        });
    }
};
