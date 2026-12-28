<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An empty condition means "any". Rules are turned off, never deleted: enrollments point to them.
        Schema::create('course_assignment_rules', function (Blueprint $table) {
            $table->id();
            // Empty for a rule of Empower that can reach every practice.
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('partner', 20)->nullable();
            $table->char('state_code', 2)->nullable();
            $table->foreignId('training_role_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->string('effect', 20);
            $table->boolean('is_active')->default(true);
            // Both days count.
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'is_active']);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->foreignId('assignment_rule_id')->nullable()->after('enrollment_batch_id')->constrained('course_assignment_rules')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropConstrainedForeignId('assignment_rule_id'));
        Schema::dropIfExists('course_assignment_rules');
    }
};
