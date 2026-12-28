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
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Seeder;

/** Made-up people and practices for local work. Safe to run again. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Company::query()->where('slug', 'demo-riverside')->doesntExist()) {
            $this->createPractices();
        }

        // Riverside has bought training, Lakeside has not.
        app(SyncEntitlement::class)->handle(
            Company::query()->where('slug', 'demo-riverside')->sole(),
            new EntitlementState('order:demo-1', 1, EntitlementStatus::Active, now()->startOfYear(), orderId: 'demo-1', product: 'professional'),
        );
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
        $clinical->managers()->attach($people[1], ['company_id' => $riverside->id]);
        $clinical->members()->attach($people[2], ['company_id' => $riverside->id]);
    }
}
