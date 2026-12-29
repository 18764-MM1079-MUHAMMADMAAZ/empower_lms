<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('asks_feedback')->default(true)->after('gives_certificate');
        });

        Schema::create('course_feedback', function (Blueprint $table) {
            $table->id();
            // Only so that everyone answers once. No page or file shows who it was.
            $table->foreignId('enrollment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('usefulness');
            $table->unsignedTinyInteger('clarity');
            $table->string('comment', 1000)->nullable();
            // The day without the time, which could give away who it was.
            $table->date('given_on');

            $table->index(['course_id', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_feedback');
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('asks_feedback'));
    }
};
