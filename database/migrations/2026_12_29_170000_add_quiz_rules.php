<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->boolean('watch_leaving')->default(true);
            // Handed in when someone has left this many times. Empty: only a warning.
            $table->unsignedSmallInteger('max_leaves')->nullable();
            $table->boolean('full_screen')->default(false);
            $table->boolean('show_name')->default(true);
            $table->boolean('no_going_back')->default(false);
            $table->boolean('one_device')->default(false);
            $table->boolean('needs_statement')->default(false);
            $table->boolean('new_questions_first')->default(false);
            $table->unsignedSmallInteger('retry_wait_hours')->nullable();
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            // The rules when it began. Empty for older and imported attempts, which had none.
            $table->json('rules')->nullable();
            // The question someone has reached, for quizzes without going back.
            $table->unsignedSmallInteger('position')->default(1);
            // A hash of what the session of the device holds.
            $table->char('device', 64)->nullable();
            $table->timestamp('statement_accepted_at')->nullable();
            $table->boolean('ended_by_leaving')->default(false);
        });

        // Each time someone left an open quiz. A hint for their practice, never a proof.
        Schema::create('quiz_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->timestamp('left_at');
            $table->timestamp('returned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_leaves');
        Schema::table('quiz_attempts', fn (Blueprint $table) => $table->dropColumn(['rules', 'position', 'device', 'statement_accepted_at', 'ended_by_leaving']));
        Schema::table('quizzes', fn (Blueprint $table) => $table->dropColumn(['watch_leaving', 'max_leaves', 'full_screen', 'show_name', 'no_going_back', 'one_device', 'needs_statement', 'new_questions_first', 'retry_wait_hours']));
    }
};
