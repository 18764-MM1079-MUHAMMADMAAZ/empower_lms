<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Roles\Enums\AccessRole;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesMembers;
use Tests\TestCase;

class CompanyLogoTest extends TestCase
{
    use CreatesMembers, RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Company::LOGO_DISK);
        $this->seed(ReferenceDataSeeder::class);
        $this->company = Company::factory()->create();
        $this->admin = $this->member($this->company, AccessRole::CompanyAdmin)->user;
    }

    private function change(int $width = 600, int $height = 200): string
    {
        Livewire::actingAs($this->admin)->test('practice-logo', ['companyId' => $this->company->id])
            ->set('picture', UploadedFile::fake()->image('logo.png', $width, $height))->call('save')->assertHasNoErrors()->assertSee('The logo is saved');

        return $this->company->refresh()->logo_path;
    }

    public function test_people_see_the_logo_of_their_practice_and_nobody_else_does(): void
    {
        $this->change();
        $url = $this->company->logoUrl();
        $this->get(route('company.logo'))->assertOk()->assertSee($url);
        $this->actingAs($this->member($this->company)->user)->get(route('dashboard'))->assertSee($url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('company.logo'))->assertForbidden();

        $stranger = $this->member(Company::factory()->create(), AccessRole::CompanyAdmin)->user;
        session()->flush();
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->get(route('company.logo'))->assertOk()->assertDontSee($url);
        Livewire::test('practice-logo', ['companyId' => $this->company->id])->assertStatus(419);

        $this->actingAs($this->platformAdmin())->get($url)->assertOk();
        $this->get(route('platform.company', $this->company))->assertOk()->assertSee($url);
    }

    public function test_a_new_logo_replaces_the_file_of_the_old_one(): void
    {
        $first = $this->change();
        $url = $this->company->logoUrl();
        $second = $this->change(300, 300);
        $this->assertNotSame($url, $this->company->logoUrl());
        $this->assertSame([$second], Storage::disk(Company::LOGO_DISK)->allFiles('logos'));
        $this->assertNotSame($first, $second);

        Livewire::test('practice-logo', ['companyId' => $this->company->id])->call('remove')->assertSee('No logo yet');
        $this->assertSame([], Storage::disk(Company::LOGO_DISK)->allFiles('logos'));
        $this->get($url)->assertNotFound();
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'company.logo_changed')->count());
    }

    public function test_only_a_usable_picture_becomes_the_logo(): void
    {
        $page = Livewire::actingAs($this->admin)->test('practice-logo', ['companyId' => $this->company->id])->call('save')->assertHasErrors('picture');

        foreach ([UploadedFile::fake()->image('l.png', 300, 20), UploadedFile::fake()->image('l.png', 1900, 100), UploadedFile::fake()->image('l.png', 2100, 900), UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')] as $file) {
            $page->set('picture', $file)->call('save')->assertHasErrors('picture');
        }

        $this->assertNull($this->company->refresh()->logo_path);
        $this->assertSame([], Storage::disk(Company::LOGO_DISK)->allFiles('logos'));
    }
}
