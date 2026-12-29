<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Not to be confused with "sessions", where the framework keeps who is signed in.
        Schema::create('training_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lesson_id');
            $table->unsignedBigInteger('course_id');
            // Empty for one that Empower holds for every practice.
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('place')->nullable();
            $table->string('join_url', 500)->nullable();
            $table->string('trainer')->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['lesson_id', 'starts_at']);
            $table->index(['company_id', 'starts_at']);
            $table->index('starts_at');
            $table->foreign(['lesson_id', 'course_id'])->references(['id', 'course_id'])->on('lessons')->restrictOnDelete();
        });

        Schema::create('training_session_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->string('state', 20);
            $table->foreignId('booked_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('booked_at');
            $table->foreignId('marked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('marked_at')->nullable();
            $table->timestamp('reminded_at')->nullable();

            $table->unique(['training_session_id', 'enrollment_id'], 'session_bookings_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_session_bookings');
        Schema::dropIfExists('training_sessions');
    }
};
