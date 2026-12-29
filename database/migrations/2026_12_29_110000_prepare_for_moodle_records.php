<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What came from which record of Moodle, so that the import can run again.
        Schema::create('moodle_records', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->unsignedBigInteger('moodle_id');
            $table->unsignedBigInteger('record_id');
            $table->timestamps();

            $table->unique(['kind', 'moodle_id']);
        });

        // A practice from Moodle has no practice ID until the Marketplace has given it one there.
        Schema::table('companies', fn (Blueprint $table) => $table->string('external_practice_id')->collation('utf8mb4_bin')->nullable()->change());
        // False for people from Moodle until they first sign in with this practice.
        Schema::table('company_members', fn (Blueprint $table) => $table->boolean('has_arrived')->default(true)->after('membership_status'));
        // Moodle's final score, for training that was finished there.
        Schema::table('enrollments', fn (Blueprint $table) => $table->unsignedTinyInteger('imported_score')->nullable()->after('completed_at'));
        // Nobody uploaded the files from Moodle.
        Schema::table('lesson_files', fn (Blueprint $table) => $table->unsignedBigInteger('uploaded_by')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('lesson_files', fn (Blueprint $table) => $table->unsignedBigInteger('uploaded_by')->nullable(false)->change());
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropColumn('imported_score'));
        Schema::table('company_members', fn (Blueprint $table) => $table->dropColumn('has_arrived'));
        Schema::table('companies', fn (Blueprint $table) => $table->string('external_practice_id')->collation('utf8mb4_bin')->nullable(false)->change());
        Schema::dropIfExists('moodle_records');
    }
};
