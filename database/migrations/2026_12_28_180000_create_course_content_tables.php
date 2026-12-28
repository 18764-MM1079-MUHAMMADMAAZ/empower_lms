<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Removed sections and lessons are only marked, because training records will point to them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'course_id']);
            $table->index(['course_id', 'position']);
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('course_section_id');
            $table->string('title');
            $table->string('type', 20);
            $table->unsignedInteger('position');
            $table->boolean('is_required')->default(true);
            // Formatted text, cleaned before it is saved.
            $table->mediumText('body')->nullable();
            // A video at an approved host. Only its ID is kept; the address is built by the application.
            $table->string('embed_host', 20)->nullable();
            $table->string('embed_id', 40)->nullable();
            $table->string('embed_key', 40)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['course_section_id', 'position']);
            $table->foreign(['course_section_id', 'course_id'])->references(['id', 'course_id'])->on('course_sections')->restrictOnDelete();
        });

        Schema::create('lesson_files', function (Blueprint $table) {
            $table->id();
            // One file per lesson; a new upload replaces it.
            $table->foreignId('lesson_id')->unique()->constrained()->restrictOnDelete();
            $table->string('path')->unique();
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('checksum', 64);
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_files');
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('course_sections');
    }
};
