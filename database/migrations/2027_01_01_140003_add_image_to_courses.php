<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            // What people see: cut to one size.
            $table->string('image_path')->nullable();
            // The picture before it was cut, and how it was cut, so that an admin can change it later.
            $table->string('image_original_path')->nullable();
            $table->json('image_edits')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn(['image_path', 'image_original_path', 'image_edits']));
    }
};
