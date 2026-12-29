<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scorm_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->unique()->constrained()->restrictOnDelete();
            // On the "lessons" disk, with everything that was in the zip file.
            $table->string('folder', 120);
            // 1.2 or 2004: how the package talks to an LMS.
            $table->string('version', 10);
            $table->string('launch_path', 500);
            $table->string('launch_query', 1000)->nullable();
            $table->text('launch_data')->nullable();
            // What the maker asks for, in percent.
            $table->decimal('passing_score', 5, 2)->nullable();
            $table->string('original_name');
            $table->unsignedBigInteger('size');
            $table->char('checksum', 64);
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('scorm_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('lesson_id')->constrained()->restrictOnDelete();
            // The file it belongs to: another one cannot read what this one kept.
            $table->char('package_checksum', 64);
            $table->string('completion', 20);
            $table->string('success', 20);
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('location', 1000)->nullable();
            $table->mediumText('suspend_data')->nullable();
            $table->unsignedInteger('seconds')->default(0);
            $table->timestamps();

            $table->unique(['enrollment_id', 'lesson_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scorm_states');
        Schema::dropIfExists('scorm_packages');
    }
};
