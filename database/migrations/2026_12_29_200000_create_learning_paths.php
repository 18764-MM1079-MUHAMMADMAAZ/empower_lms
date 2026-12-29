<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_paths', function (Blueprint $table) {
            $table->id();
            // Empty for a path of Empower, which every practice can use.
            $table->foreignId('owner_company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20);
            $table->timestamps();

            $table->index(['owner_company_id', 'status']);
        });

        Schema::create('learning_path_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_path_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');

            $table->unique(['learning_path_id', 'course_id']);
        });

        // Only the order in which these people take the courses. What they learn is in enrollments.
        Schema::create('learning_path_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('learning_path_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('company_member_id');
            $table->foreignId('added_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('added_at');

            $table->unique(['company_member_id', 'learning_path_id']);
            $table->index(['learning_path_id', 'company_id']);
            $table->foreign(['company_member_id', 'company_id'])->references(['id', 'company_id'])->on('company_members')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_path_members');
        Schema::dropIfExists('learning_path_courses');
        Schema::dropIfExists('learning_paths');
    }
};
