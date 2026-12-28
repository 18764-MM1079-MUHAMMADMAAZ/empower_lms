<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('company_member_id');
            $table->string('role', 40);
            $table->string('status', 20);
            $table->string('reason', 500);
            $table->timestamp('requested_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            // Empty once decided: one pending request per person and role.
            $table->string('pending_role', 40)->nullable()->storedAs("if(status = 'pending', role, null)");

            $table->unique(['company_member_id', 'pending_role']);
            $table->index(['company_id', 'status', 'requested_at']);
            $table->index(['status', 'requested_at']);
            $table->foreign(['company_member_id', 'company_id'])->references(['id', 'company_id'])->on('company_members')->restrictOnDelete();
        });

        Schema::create('role_request_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 20);
            $table->string('comments', 500)->nullable();
            $table->timestamp('created_at');
        });

        // The same protection, with the same reservation, as the audit log.
        try {
            foreach (['update', 'delete'] as $operation) {
                DB::unprepared("create trigger role_request_approvals_no_{$operation} before {$operation} on role_request_approvals for each row signal sqlstate '45000' set message_text = 'Role decisions cannot be changed.'");
            }
        } catch (Throwable $e) {
            Log::critical('The role decision triggers could not be created; only the application protects the history.', ['error' => $e->getMessage()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('role_request_approvals');
        Schema::dropIfExists('role_requests');
    }
};
