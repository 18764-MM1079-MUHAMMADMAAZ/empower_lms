<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Departments\Models\Department;
use App\Modules\Entitlements\Actions\SyncEntitlement;
use App\Modules\Entitlements\Data\EntitlementState;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Roles\Actions\ChangeAccessRole;
use App\Modules\Roles\Actions\ChangePlatformAdmin;
use App\Modules\Roles\Actions\ManageSubAdmin;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Made-up people and practices for local work. Safe to run again. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // It creates a platform admin.
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is only for local work.');
        }

        if (Company::query()->where('slug', 'demo-riverside')->doesntExist()) {
            $this->createPractices();
        }

        $this->createCareCloudAdmin();
        $this->createPlatformAdmin();

        // Riverside has bought training, Lakeside has not.
        app(SyncEntitlement::class)->handle(
            Company::query()->where('slug', 'demo-riverside')->sole(),
            new EntitlementState('order:demo-1', 1, EntitlementStatus::Active, now()->startOfYear(), orderId: 'demo-1', product: 'professional'),
        );
    }

    /** At CareCloud the Office Manager runs the practice. */
    private function createCareCloudAdmin(): void
    {
        if (ExternalIdentity::query()->where('provider', ExternalIdentity::MARKETPLACE)->where('external_user_id', '900004')->exists()) {
            return;
        }

        $user = User::factory()->create(['name' => 'Carla Manager', 'email' => 'carla.manager@demo.test']);
        ExternalIdentity::factory()->for($user)->create(['external_user_id' => '900004', 'external_email' => $user->email]);
        $member = CompanyMember::factory()->for(Company::query()->where('slug', 'demo-lakeside')->sole())->for($user)
            ->create(['training_role_id' => TrainingRole::query()->where('key', TrainingRoleKey::OfficeManager)->value('id'), 'partner_role_raw' => 'Office Manager', 'is_partner_admin' => true]);
        app(ChangeAccessRole::class)->grant($member, AccessRole::CompanyAdmin, by: null);
    }

    private function createPlatformAdmin(): void
    {
        $identity = ExternalIdentity::query()->with('user')->where('provider', ExternalIdentity::MARKETPLACE)->where('external_user_id', '900009')->first()
            ?? ExternalIdentity::factory()
                ->for(User::factory()->create(['name' => 'Sam Super Admin', 'email' => 'sam.super.admin@demo.test']))
                ->create(['external_user_id' => '900009', 'external_email' => 'sam.super.admin@demo.test', 'is_staff' => true]);

        app(ChangePlatformAdmin::class)->grant($identity->user);
        $this->createSubAdmin($identity->user);
    }

    /** Looks after the courses and nothing else. */
    private function createSubAdmin(User $superAdmin): void
    {
        if (ExternalIdentity::query()->where('provider', ExternalIdentity::MARKETPLACE)->where('external_user_id', '900010')->exists()) {
            return;
        }

        $user = User::factory()->create(['name' => 'Tina Training', 'email' => 'tina.training@demo.test']);
        ExternalIdentity::factory()->for($user)->create(['external_user_id' => '900010', 'external_email' => $user->email, 'is_staff' => true]);
        $pages = [PlatformPermission::Reports, PlatformPermission::Courses, PlatformPermission::Paths, PlatformPermission::Categories];
        app(ManageSubAdmin::class)->add($user, array_column($pages, 'value'), $superAdmin);
    }

    private function createPractices(): void
    {
        $roles = TrainingRole::query()->pluck('id', 'key');

        // The same practice number at two partners: two different companies.
        $riverside = Company::factory()->create(['name' => 'Demo Riverside Clinic', 'slug' => 'demo-riverside', 'external_practice_id' => '1000001']);
        $lakeside = Company::factory()->create(['name' => 'Demo Lakeside Pediatrics', 'slug' => 'demo-lakeside', 'partner' => MarketplacePartner::CareCloud, 'external_practice_id' => '1000001', 'state_code' => 'NJ']);

        $people = collect([
            ['Alice Admin', '900001', TrainingRoleKey::Admin],
            ['Peter Provider', '900002', TrainingRoleKey::Provider],
            ['Nora Nurse', '900003', TrainingRoleKey::NursePractitioner],
        ])->map(function (array $person) use ($riverside, $roles): CompanyMember {
            [$name, $externalId, $role] = $person;
            $user = User::factory()->create(['name' => $name, 'email' => str($name)->slug('.').'@demo.test']);
            ExternalIdentity::factory()->for($user)->create(['external_user_id' => $externalId, 'external_email' => $user->email]);

            return CompanyMember::factory()->for($riverside)->for($user)->create(['training_role_id' => $roles[$role->value]]);
        });

        // Alice works in both practices.
        CompanyMember::factory()->for($lakeside)->for($people[0]->user)->create(['training_role_id' => $roles[TrainingRoleKey::Provider->value]]);

        app(ChangeAccessRole::class)->grant($people[0], AccessRole::CompanyAdmin, by: null);

        $clinical = Department::factory()->for($riverside)->create(['name' => 'Clinical']);
        $clinical->members()->attach($people[2], ['company_id' => $riverside->id]);
    }
}
