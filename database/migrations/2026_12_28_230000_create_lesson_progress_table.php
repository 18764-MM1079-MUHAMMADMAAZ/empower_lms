<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', fn (Blueprint $table) => $table->unique(['id', 'course_id']));
        Schema::table('lessons', fn (Blueprint $table) => $table->unique(['id', 'course_id']));

        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('lesson_id');
            // The same in both keys below: a lesson only counts for an enrollment in its own course.
            $table->unsignedBigInteger('course_id');
            $table->timestamp('opened_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['enrollment_id', 'lesson_id']);
            $table->foreign(['enrollment_id', 'course_id'])->references(['id', 'course_id'])->on('enrollments')->restrictOnDelete();
            $table->foreign(['lesson_id', 'course_id'])->references(['id', 'course_id'])->on('lessons')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_progress');
        Schema::table('lessons', fn (Blueprint $table) => $table->dropUnique(['id', 'course_id']));
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropUnique(['id', 'course_id']));
    }
};
