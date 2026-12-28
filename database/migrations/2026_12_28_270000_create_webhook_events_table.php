<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only events with a valid signature get here.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('external_event_id', 100)->collation('utf8mb4_bin')->unique();
            $table->string('type', 60);
            $table->string('reason', 100)->nullable();
            // Encrypted: it can hold a name and an email address.
            $table->longText('payload');
            $table->string('status', 20);
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error', 100)->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'received_at']);
        });

        // The newest state of the Marketplace that was applied; an older one is ignored.
        Schema::table('companies', fn (Blueprint $table) => $table->unsignedBigInteger('external_version')->nullable());
        Schema::table('external_identities', function (Blueprint $table) {
            $table->unsignedBigInteger('external_version')->nullable();
            $table->boolean('lms_access')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('external_identities', fn (Blueprint $table) => $table->dropColumn(['external_version', 'lms_access']));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('external_version'));
        Schema::dropIfExists('webhook_events');
    }
};
