<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Next to a quiz in a small window, another one can be read without leaving the quiz. */
    public function up(): void
    {
        Schema::table('quizzes', fn (Blueprint $table) => $table->boolean('full_screen')->default(true)->change());
        DB::table('quizzes')->update(['full_screen' => true]);
    }

    /** Which quizzes had it before is not known, so they keep it. */
    public function down(): void
    {
        Schema::table('quizzes', fn (Blueprint $table) => $table->boolean('full_screen')->default(false)->change());
    }
};
