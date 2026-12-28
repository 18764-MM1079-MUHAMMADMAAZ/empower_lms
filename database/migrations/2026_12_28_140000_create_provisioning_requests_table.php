<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provisioning_requests', function (Blueprint $table) {
            $table->id();
            $table->string('external_user_id')->collation('utf8mb4_bin');
            $table->string('partner', 20);
            $table->string('external_practice_id')->collation('utf8mb4_bin');
            // The verified sign-in, so that a background retry can finish. Emptied when it is over.
            $table->json('claims')->nullable();
            $table->foreignId('training_role_id')->constrained()->restrictOnDelete();
            $table->string('role_source', 20);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->string('refusal', 40)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 100)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            // One pending request per person and practice, however often they click.
            $table->char('pending_key', 64)->nullable()->unique();

            $table->index(['external_user_id', 'partner', 'external_practice_id'], 'provisioning_requests_person_practice_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provisioning_requests');
    }
};
