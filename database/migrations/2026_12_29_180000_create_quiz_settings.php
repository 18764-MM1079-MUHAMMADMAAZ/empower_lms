<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row at most. Without it QuizSetting::MAX_LEAVES counts.
        Schema::create('quiz_settings', function (Blueprint $table) {
            $table->id();
            // Empty: only a warning.
            $table->unsignedSmallInteger('max_leaves')->nullable();
            $table->timestamps();
        });

        // Quizzes that only warned are handed in after five times from now on.
        DB::table('quizzes')->whereNull('max_leaves')->where(fn ($either) => $either->where('watch_leaving', true)->orWhere('full_screen', true))->update(['max_leaves' => 5]);
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_settings');
    }
};
