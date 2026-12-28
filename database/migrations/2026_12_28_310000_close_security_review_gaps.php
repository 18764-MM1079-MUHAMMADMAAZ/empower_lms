<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_identities', function (Blueprint $table) {
            // What the Marketplace last said about the account itself, apart from LMS access.
            $table->boolean('is_active')->default(true)->after('is_staff');
        });

        Schema::table('report_exports', function (Blueprint $table) {
            // The departments whose people are in the file. Null is everyone.
            $table->json('department_ids')->nullable()->after('filters');
        });
    }

    public function down(): void
    {
        Schema::table('report_exports', fn (Blueprint $table) => $table->dropColumn('department_ids'));
        Schema::table('external_identities', fn (Blueprint $table) => $table->dropColumn('is_active'));
    }
};
