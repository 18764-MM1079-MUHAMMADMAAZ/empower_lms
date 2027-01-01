<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** People see the points of their colleagues only where the practice has decided so. */
    public function up(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->boolean('shows_leaderboard')->default(false));
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('shows_leaderboard'));
    }
};
