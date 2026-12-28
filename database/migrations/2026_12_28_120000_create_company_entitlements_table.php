<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('external_entitlement_id')->collation('utf8mb4_bin')->unique();
            $table->string('external_order_id')->nullable();
            $table->string('product', 50)->nullable();
            $table->string('access_scope', 30);
            $table->string('status', 20);
            // Not timestamps: those cannot hold a date after January 2038.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->unsignedBigInteger('external_version');
            $table->timestamp('last_synced_at');
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_entitlements');
    }
};
