<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** One role runs a practice, as in the former LMS. Everyone who was a Company Manager becomes a Company Admin. */
return new class extends Migration
{
    public function up(): void
    {
        $id = fn (string $name): ?int => DB::table('roles')->where('name', $name)->value('id');
        [$manager, $admin] = [$id('company_manager'), $id('company_admin')];

        if ($manager === null || $admin === null) {
            return;
        }

        DB::transaction(function () use ($manager, $admin): void {
            $held = DB::table('model_has_roles')->where('role_id', $manager)->get(['model_type', 'model_id', 'company_id']);
            DB::table('model_has_roles')->insertOrIgnore($held->map(fn (object $row): array => ['role_id' => $admin] + (array) $row)->all());
            DB::table('companies')->whereIn('id', $held->pluck('company_id'))->whereNull('initial_admin_assigned_at')->update(['initial_admin_assigned_at' => now()]);
            DB::table('model_has_roles')->where('role_id', $manager)->delete();
            DB::table('role_has_permissions')->where('role_id', $manager)->delete();
            DB::table('roles')->where('id', $manager)->delete();
        });
    }

    /** Who was a Company Manager before is not known any more. */
    public function down(): void {}
};
