<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_admins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Values of PlatformPermission. Earlier ones are in the audit log.
            $table->json('permissions');
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            // One open grant per person; ended ones stay as history.
            $table->unsignedBigInteger('open_user_id')->nullable()->storedAs('if(revoked_at is null, user_id, null)')->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_admins');
    }
};
