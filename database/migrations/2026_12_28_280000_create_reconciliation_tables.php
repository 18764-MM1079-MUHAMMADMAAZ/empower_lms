<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set when a complete list of the Marketplace no longer has the entitlement. It gives no access
        // then, and everything else about it stays as it was last reported.
        Schema::table('company_entitlements', fn (Blueprint $table) => $table->timestamp('missing_since')->nullable()->after('last_synced_at'));

        Schema::create('reconciliation_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20);
            $table->boolean('is_dry_run');
            $table->foreignId('started_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('snapshot_id', 100)->nullable();
            $table->json('counts');
            $table->string('problem', 150)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // What a run changed, would have changed or could not settle.
        Schema::create('reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reconciliation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('subject');
            $table->string('change', 30);
            $table->boolean('is_unresolved');
            $table->timestamps();

            $table->index(['reconciliation_run_id', 'is_unresolved']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_items');
        Schema::dropIfExists('reconciliation_runs');
        Schema::table('company_entitlements', fn (Blueprint $table) => $table->dropColumn('missing_since'));
    }
};
