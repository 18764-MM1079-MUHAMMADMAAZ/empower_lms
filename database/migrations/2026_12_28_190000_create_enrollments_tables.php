<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One action that enrolled people, with what it did. Each person gets one email per batch.
        Schema::create('enrollment_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('enrolled');
            $table->unsignedInteger('already_enrolled');
            $table->unsignedInteger('already_finished');
            $table->timestamps();

            $table->unique(['id', 'company_id']);
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('company_member_id');
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            // 1 the first time someone takes the course, 2 the next time.
            $table->unsignedInteger('cycle');
            $table->string('assignment_source', 20);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('enrollment_batch_id')->nullable();
            $table->timestamp('enrolled_at');
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            // Empty once finished or withdrawn: one open enrollment per person and course, any number of old ones.
            $table->unsignedBigInteger('open_course_id')->nullable()->storedAs("if(status in ('active', 'suspended'), course_id, null)");

            $table->unique(['company_member_id', 'open_course_id']);
            $table->unique(['company_member_id', 'course_id', 'cycle']);
            $table->index(['company_id', 'status', 'enrolled_at']);
            $table->foreign(['company_member_id', 'company_id'])->references(['id', 'company_id'])->on('company_members')->restrictOnDelete();
            $table->foreign(['enrollment_batch_id', 'company_id'])->references(['id', 'company_id'])->on('enrollment_batches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('enrollment_batches');
    }
};
