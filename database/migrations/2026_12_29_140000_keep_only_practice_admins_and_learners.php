<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A practice has Practice Admins and learners. Whoever held one of the other roles is a learner now. */
return new class extends Migration
{
    private const array FORMER = ['department_manager', 'office_manager', 'instructor'];

    public function up(): void
    {
        // What the Marketplace last said; null until it says something.
        Schema::table('company_members', fn (Blueprint $table) => $table->boolean('is_partner_admin')->nullable()->after('partner_role_raw'));

        DB::transaction(function (): void {
            $ids = DB::table('roles')->whereIn('name', self::FORMER)->pluck('id');
            DB::table('model_has_roles')->whereIn('role_id', $ids)->delete();
            DB::table('role_has_permissions')->whereIn('role_id', $ids)->delete();
            DB::table('roles')->whereIn('id', $ids)->delete();

            // Nobody can approve these any more. Decided requests stay as they were.
            DB::table('role_requests')->whereIn('role', self::FORMER)->where('status', 'pending')->update(['status' => 'cancelled', 'decided_at' => now(), 'updated_at' => now()]);
        });
    }

    /** Who held the former roles is not known any more. */
    public function down(): void
    {
        Schema::table('company_members', fn (Blueprint $table) => $table->dropColumn('is_partner_admin'));
    }
};
