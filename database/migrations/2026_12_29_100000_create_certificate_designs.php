<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_designs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        // Every save adds a version. Issued certificates point to theirs, so they keep their look.
        Schema::create('certificate_design_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('certificate_design_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('layout');
            $table->string('background_path')->nullable();
            $table->string('background_mime', 20)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['certificate_design_id', 'version']);
        });

        // One row at most. Without it the values of config/certificates.php count.
        Schema::create('certificate_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('public_verification');
            $table->foreignId('standard_design_id')->nullable()->constrained('certificate_designs')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('courses', fn (Blueprint $table) => $table->foreignId('certificate_design_id')->nullable()->after('gives_certificate')->constrained()->restrictOnDelete());
        Schema::table('certificates', fn (Blueprint $table) => $table->foreignId('certificate_design_version_id')->nullable()->after('design')->constrained()->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('certificates', fn (Blueprint $table) => $table->dropConstrainedForeignId('certificate_design_version_id'));
        Schema::table('courses', fn (Blueprint $table) => $table->dropConstrainedForeignId('certificate_design_id'));
        Schema::dropIfExists('certificate_settings');
        Schema::dropIfExists('certificate_design_versions');
        Schema::dropIfExists('certificate_designs');
    }
};
