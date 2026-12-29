<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('policies', function (Blueprint $table) {
            $table->id();
            // Empty for a policy of Empower, which is for every practice.
            $table->foreignId('owner_company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->string('title');
            $table->string('status', 20);
            // The text that admins work on. People read the versions.
            $table->mediumText('body')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            // The number of the version people read now, and of the oldest one whose confirmation still counts.
            $table->unsignedInteger('current_version')->nullable();
            $table->unsignedInteger('needed_version')->nullable();
            $table->timestamp('needed_since')->nullable();
            $table->timestamps();

            $table->index(['status', 'owner_company_id']);
        });

        // Never changed: it is what people have confirmed.
        Schema::create('policy_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->mediumText('body')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at');

            $table->unique(['policy_id', 'number']);
        });

        Schema::create('policy_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('company_member_id');
            // As it was on that day.
            $table->string('person_name');
            $table->timestamp('accepted_at');

            $table->unique(['company_member_id', 'policy_version_id']);
            $table->foreign(['company_member_id', 'company_id'])->references(['id', 'company_id'])->on('company_members')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('policy_acceptances');
        Schema::dropIfExists('policy_versions');
        Schema::dropIfExists('policies');
    }
};
