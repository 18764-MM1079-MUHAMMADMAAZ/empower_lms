<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->boolean('gives_certificate')->default(true)->after('lessons_in_order'));

        // What a certificate says never changes, so the names are copies and not links.
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Random, because whoever knows it can check the certificate.
            $table->string('number', 20)->unique();
            // The design it was issued with; see resources/views/certificates.
            $table->string('design', 20);
            $table->string('learner_name');
            $table->string('course_title');
            $table->string('company_name');
            $table->timestamp('completed_at');
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->index(['user_id', 'completed_at']);
            $table->index(['company_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('gives_certificate'));
    }
};
