<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('pass_percent');
            // Empty: no limit.
            $table->unsignedSmallInteger('max_attempts')->nullable();
            $table->unsignedSmallInteger('time_limit_minutes')->nullable();
            // Empty: all questions, otherwise this many, drawn at random for each attempt.
            $table->unsignedSmallInteger('questions_per_attempt')->nullable();
            $table->boolean('shuffle');
            $table->timestamps();
        });

        // Written anew each time the quiz is saved. Attempts keep their own copy.
        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('type', 20);
            $table->text('text');
            // A list of {text, correct}.
            $table->json('options');
            $table->timestamps();

            $table->index(['quiz_id', 'position']);
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('quiz_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            // The questions as they were shown, with the right answers. Never sent to the browser.
            $table->json('questions');
            $table->json('answers');
            $table->unsignedTinyInteger('pass_percent');
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedSmallInteger('correct')->nullable();
            $table->unsignedTinyInteger('score_percent')->nullable();
            $table->boolean('passed')->nullable();
            $table->timestamps();
            // One open attempt at a time.
            $table->boolean('is_open')->nullable()->storedAs('if(submitted_at is null, 1, null)');

            $table->unique(['enrollment_id', 'quiz_id', 'number']);
            $table->unique(['enrollment_id', 'quiz_id', 'is_open']);
            $table->index(['is_open', 'expires_at']);
            $table->index('submitted_at');
        });

        // One more attempt than the quiz allows, given to one person.
        Schema::create('quiz_extra_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('quiz_id')->constrained()->restrictOnDelete();
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_extra_attempts');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('quizzes');
    }
};
