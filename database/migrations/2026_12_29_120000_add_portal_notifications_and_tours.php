<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        // The portals whose tour someone has seen, so that it opens by itself only once.
        Schema::table('users', fn (Blueprint $table) => $table->json('tours_seen')->nullable()->after('last_login_at'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('tours_seen'));
        Schema::dropIfExists('notifications');
    }
};
