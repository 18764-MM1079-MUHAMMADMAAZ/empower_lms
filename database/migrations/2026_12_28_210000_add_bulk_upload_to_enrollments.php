<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollment_batches', function (Blueprint $table) {
            $table->string('source', 20)->default('manual')->after('created_by');
            $table->unsignedInteger('invited')->default(0)->after('already_finished');
        });

        Schema::table('invitations', function (Blueprint $table) {
            $table->unique(['id', 'company_id']);
        });

        // What an invited person is enrolled in when they join.
        Schema::create('invitation_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('invitation_id');
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('enrollment_batch_id');
            $table->timestamp('created_at');

            $table->unique(['invitation_id', 'course_id']);
            $table->foreign(['invitation_id', 'company_id'])->references(['id', 'company_id'])->on('invitations')->restrictOnDelete();
            $table->foreign(['enrollment_batch_id', 'company_id'])->references(['id', 'company_id'])->on('enrollment_batches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_courses');
        Schema::table('invitations', fn (Blueprint $table) => $table->dropUnique(['id', 'company_id']));
        Schema::table('enrollment_batches', fn (Blueprint $table) => $table->dropColumn(['source', 'invited']));
    }
};
