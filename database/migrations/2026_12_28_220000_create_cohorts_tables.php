<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cohorts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['id', 'company_id']);
        });

        Schema::create('cohort_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('cohort_id');
            $table->unsignedBigInteger('company_member_id');
            $table->timestamps();

            $table->unique(['cohort_id', 'company_member_id']);
            $table->foreign(['cohort_id', 'company_id'])->references(['id', 'company_id'])->on('cohorts')->restrictOnDelete();
            $table->foreign(['company_member_id', 'company_id'])->references(['id', 'company_id'])->on('company_members')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_members');
        Schema::dropIfExists('cohorts');
    }
};
