<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Null is a report of all companies.
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 30);
            $table->string('format', 10);
            $table->json('filters');
            $table->string('status', 20);
            $table->unsignedInteger('rows')->nullable();
            $table->string('path')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'company_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
