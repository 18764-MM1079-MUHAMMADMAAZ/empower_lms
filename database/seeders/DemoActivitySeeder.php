<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Certificates\Actions\IssueCertificate;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A year of made-up training in made-up practices, to look at overviews and reports with. Not part of the normal seeding,
 * because people and certificates cannot be deleted again: php artisan db:seed --class=DemoActivitySeeder
 */
class DemoActivitySeeder extends Seeder
{
    private const array PRACTICES = [
        'Maple Grove Family Medicine' => 'TX', 'Lone Star Cardiology' => 'TX', 'Hill Country Orthopedics' => 'TX', 'Gulf Coast Dermatology' => 'TX', 'Bayou Internal Medicine' => 'LA',
        'Garden State Pediatrics' => 'NJ', 'Hudson Valley Neurology' => 'NY', 'Empire Primary Care' => 'NY', 'Liberty Pain Center' => 'PA', 'Sunshine Urgent Care' => 'FL', 'Palm Bay Women\'s Health' => 'FL', 'Everglades Eye Care' => 'FL',
        'Peachtree Behavioral Health' => 'GA', 'Blue Ridge Rheumatology' => 'NC', 'Buckeye Sleep Clinic' => 'OH', 'Great Lakes Podiatry' => 'MI', 'Prairie Allergy Partners' => 'IL', 'Desert Sky Oncology' => 'AZ',
        'Golden Gate Gastroenterology' => 'CA', 'Pacific Spine Institute' => 'CA', 'Evergreen Family Practice' => 'WA', 'Front Range Physical Therapy' => 'CO',
    ];

    private const array COURSES = ['HIPAA Privacy and Security', 'Bloodborne Pathogens', 'Fraud, Waste and Abuse', 'Workplace Harassment Prevention', 'OSHA Essentials', 'Cybersecurity Awareness', 'Infection Control', 'Cultural Competency', 'Opioid Prescribing Safety'];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is only for local work.');
        }

        if (Company::query()->where('slug', 'like', 'demo-activity-%')->exists()) {
            return;
        }

        // The same numbers every time.
        mt_srand(2026);
        DB::transaction(function (): void {
            $roles = TrainingRole::query()->where('is_active', true)->pluck('id')->all();
            $courses = array_map(fn (string $title): Course => Course::factory()->create(['title' => $title.' (demo)', 'description' => 'Made up for local work.']), self::COURSES);

            foreach (array_keys(self::PRACTICES) as $index => $name) {
                $this->practice($index, $name, $roles, $courses);
            }
        });
        mt_srand();
    }

    /**
     * @param  list<int>  $roles
     * @param  list<Course>  $courses
     */
    private function practice(int $index, string $name, array $roles, array $courses): void
    {
        $company = Company::factory()->create([
            'name' => 'Demo '.$name, 'slug' => 'demo-activity-'.$index, 'state_code' => self::PRACTICES[$name],
            'partner' => $index % 3 === 0 ? MarketplacePartner::CareCloud : MarketplacePartner::TalkEhr, 'external_practice_id' => (string) (7000000 + $index),
        ]);

        if ($index % 5 !== 4) {
            $ends = match (true) {
                $index % 7 === 0 => now()->addDays(6 + 3 * $index),
                $index % 2 === 0 => now()->addDays(150 + 9 * $index),
                default => null,
            };
            CompanyEntitlement::factory()->for($company)->create(['external_entitlement_id' => 'demo-activity:'.$index, 'starts_at' => now()->subMonths(13), 'ends_at' => $ends]);
        }

        $diligence = mt_rand(45, 90);

        foreach (range(1, mt_rand(4, 18)) as $number) {
            $joined = now()->subDays(mt_rand(3, 420));
            $user = User::factory()->create(['email' => "person{$number}.practice{$index}@example.test"]);
            $member = CompanyMember::factory()->for($company)->for($user)->create(['training_role_id' => $roles[mt_rand(0, count($roles) - 1)], 'joined_at' => $joined]);

            foreach ($courses as $position => $course) {
                if (mt_rand(0, 100) > 88 - 8 * $position) {
                    continue;
                }

                $enrolled = $joined->copy()->addDays(mt_rand(0, max(0, (int) $joined->diffInDays(now()) - 1)));
                $finished = $enrolled->copy()->addDays(mt_rand(1, 40))->addMinutes(mt_rand(0, 600));
                $enrollment = Enrollment::factory()->for($member, 'member')->for($course)->create(match (true) {
                    mt_rand(1, 100) <= $diligence && $finished->isPast() => ['status' => EnrollmentStatus::Completed, 'enrolled_at' => $enrolled, 'completed_at' => $finished],
                    mt_rand(1, 100) <= 6 => ['status' => EnrollmentStatus::Suspended, 'enrolled_at' => $enrolled, 'suspended_at' => now()],
                    default => ['enrolled_at' => $enrolled],
                });

                if ($enrollment->status === EnrollmentStatus::Completed) {
                    app(IssueCertificate::class)->for($enrollment->load('member.user', 'course', 'company'), issuedAt: $finished);
                }
            }
        }
    }
}
