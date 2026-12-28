<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Deletes are restricted throughout: training history hangs off these rows. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('partner', 20);
            $table->string('external_practice_id')->collation('utf8mb4_bin');
            $table->char('state_code', 2)->nullable();
            $table->string('state_source', 20)->nullable();
            $table->string('status', 20)->default('active');
            // Set once and never cleared: only the very first admin is appointed automatically.
            $table->timestamp('initial_admin_assigned_at')->nullable();
            $table->timestamps();

            // Two partners can use the same practice number.
            $table->unique(['partner', 'external_practice_id']);
        });

        Schema::create('company_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('training_role_id')->constrained()->restrictOnDelete();
            $table->string('role_source', 20);
            $table->string('partner_role_raw')->nullable();
            $table->string('membership_status', 20)->default('active');
            $table->timestamp('joined_at');
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
            // Lets other tables require that a member belongs to the same company.
            $table->unique(['id', 'company_id']);
        });

        Schema::create('membership_suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_member_id')->constrained()->restrictOnDelete();
            $table->string('reason', 40);
            $table->foreignId('started_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            // Empty once ended, so a reason can be open once and still recur later.
            $table->string('open_reason', 40)->nullable()->storedAs('if(ended_at is null, reason, null)');

            $table->unique(['company_member_id', 'open_reason']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_suspensions');
        Schema::dropIfExists('company_members');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('training_roles');
    }
};
