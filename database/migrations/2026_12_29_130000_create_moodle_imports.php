<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uploaded exports. They hold personal data and are removed after a few days.
        Schema::create('moodle_export_files', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('path');
            $table->unsignedBigInteger('size');
            $table->mediumText('manifest');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::create('moodle_imports', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->foreignId('moodle_export_file_id')->nullable()->constrained()->nullOnDelete();
            // Stays when the file is gone.
            $table->string('file_name')->nullable();
            $table->boolean('is_trial');
            $table->string('status', 20)->index();
            // Not json: MySQL sorts its keys, and the order of the report means something.
            $table->mediumText('counts');
            $table->mediumText('notes');
            $table->text('problem')->nullable();
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moodle_imports');
        Schema::dropIfExists('moodle_export_files');
    }
};
