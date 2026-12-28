<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email');
            $table->foreignId('training_role_id')->constrained()->restrictOnDelete();
            // Filled when the invitation answers a request to join: then only that person can use it.
            $table->string('external_user_id')->nullable()->collation('utf8mb4_bin');
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('status', 20);
            $table->timestamp('last_sent_at');
            $table->timestamp('expires_at');
            $table->foreignId('accepted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            // Empty once used or cancelled, so a practice has one open invitation per email address.
            $table->string('open_email')->nullable()->storedAs("if(status = 'open', email, null)");

            $table->unique(['company_id', 'open_email']);
            $table->index(['company_id', 'external_user_id']);
        });

        Schema::create('join_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('external_user_id')->collation('utf8mb4_bin');
            $table->string('name');
            $table->string('email');
            $table->foreignId('training_role_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->timestamp('requested_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'external_user_id']);
            $table->index(['status', 'requested_at']);
        });

        Schema::table('provisioning_requests', function (Blueprint $table) {
            $table->foreignId('invitation_id')->nullable()->after('role_source')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('provisioning_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('invitation_id'));
        Schema::dropIfExists('join_requests');
        Schema::dropIfExists('invitations');
    }
};
