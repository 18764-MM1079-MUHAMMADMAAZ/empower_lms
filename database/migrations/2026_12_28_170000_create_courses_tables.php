<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ownership (courses.owner_company_id) and availability (company_courses) are separate things. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            // Empty for a global course.
            $table->foreignId('owner_company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('course_categories')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20);
            // Global courses only: whether practices without their own setting get the course.
            $table->boolean('is_available_by_default')->default(true);
            $table->timestamps();

            $table->index(['owner_company_id', 'status']);
        });

        Schema::create('course_prerequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('required_course_id')->constrained('courses')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['course_id', 'required_course_id']);
        });

        Schema::create('company_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->boolean('is_available');
            // Both days count.
            $table->date('available_from')->nullable();
            $table->date('available_until')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'course_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_courses');
        Schema::dropIfExists('course_prerequisites');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('course_categories');
    }
};
