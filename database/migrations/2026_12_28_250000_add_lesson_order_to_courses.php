<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Whether the lessons that are needed must be done one after the other.
        Schema::table('courses', fn (Blueprint $table) => $table->boolean('lessons_in_order')->default(false)->after('is_available_by_default'));
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('lessons_in_order'));
    }
};
