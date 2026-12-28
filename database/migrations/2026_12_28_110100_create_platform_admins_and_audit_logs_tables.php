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
        Schema::table('external_identities', function (Blueprint $table) {
            // What the Marketplace said at the last sign-in.
            $table->boolean('is_staff')->default(false)->after('external_email');
        });

        Schema::create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Empty when it was done from the server console.
            $table->foreignId('granted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            // One open grant per person; ended ones stay as history.
            $table->unsignedBigInteger('open_user_id')->nullable()->storedAs('if(revoked_at is null, user_id, null)')->unique();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at');

            $table->index(['company_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        // MySQL may not let this database user create triggers. The model refuses changes as well, so
        // that must not stop a deployment.
        try {
            foreach (['update', 'delete'] as $operation) {
                DB::unprepared("create trigger audit_logs_no_{$operation} before {$operation} on audit_logs for each row signal sqlstate '45000' set message_text = 'The audit log cannot be changed.'");
            }
        } catch (Throwable $e) {
            Log::critical('The audit log triggers could not be created; only the application protects the log.', ['error' => $e->getMessage()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('platform_admins');
        Schema::table('external_identities', fn (Blueprint $table) => $table->dropColumn('is_staff'));
    }
};
