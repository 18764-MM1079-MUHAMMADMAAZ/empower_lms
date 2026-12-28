<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The two-column foreign keys make the database refuse links between different companies. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['id', 'company_id']);
            $table->foreign(['parent_id', 'company_id'])->references(['id', 'company_id'])->on('departments')->restrictOnDelete();
        });

        foreach (['department_members', 'department_managers'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('department_id');
                $table->unsignedBigInteger('company_member_id');
                $table->timestamps();

                $table->unique(['department_id', 'company_member_id']);
                $table->foreign(['department_id', 'company_id'])->references(['id', 'company_id'])->on('departments')->restrictOnDelete();
                $table->foreign(['company_member_id', 'company_id'])->references(['id', 'company_id'])->on('company_members')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('department_managers');
        Schema::dropIfExists('department_members');
        Schema::dropIfExists('departments');
    }
};
