<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // All of them empty: no due date, valid without an end, not repeated.
        Schema::table('courses', function (Blueprint $table) {
            $table->unsignedSmallInteger('due_days')->nullable();
            $table->unsignedSmallInteger('valid_months')->nullable();
            // How long before the end of the validity people are enrolled again.
            $table->unsignedSmallInteger('renew_days')->nullable();
        });

        // Goes before the days of the course.
        Schema::table('course_assignment_rules', fn (Blueprint $table) => $table->unsignedSmallInteger('due_days')->nullable());

        // Days where the practices are, not moments. Both days still count.
        Schema::table('enrollments', function (Blueprint $table) {
            $table->date('due_on')->nullable();
            $table->date('expires_on')->nullable();
            // The last reminder that was sent for this due date, see ReminderStage.
            $table->unsignedTinyInteger('reminder_stage')->default(0);

            $table->index(['company_id', 'due_on']);
            $table->index(['company_id', 'expires_on']);
        });

        Schema::table('certificates', fn (Blueprint $table) => $table->date('expires_on')->nullable());
    }

    public function down(): void
    {
        Schema::table('certificates', fn (Blueprint $table) => $table->dropColumn('expires_on'));
        Schema::table('enrollments', function (Blueprint $table) {
            // The foreign key keeps an index on the company of its own.
            $table->dropIndex(['company_id', 'due_on']);
            $table->dropIndex(['company_id', 'expires_on']);
            $table->dropColumn(['due_on', 'expires_on', 'reminder_stage']);
        });
        Schema::table('course_assignment_rules', fn (Blueprint $table) => $table->dropColumn('due_days'));
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn(['due_days', 'valid_months', 'renew_days']));
    }
};
