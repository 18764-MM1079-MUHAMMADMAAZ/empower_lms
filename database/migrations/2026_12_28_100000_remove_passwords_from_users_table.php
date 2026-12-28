<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** People sign in through the Marketplace only. Their email can change, so it identifies nobody. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->dropColumn(['password', 'remember_token', 'email_verified_at']);
            $table->index('email');
            $table->string('status', 20)->default('active')->after('email');
            $table->timestamp('last_login_at')->nullable()->after('status');
        });

        Schema::drop('password_reset_tokens');
    }
};
