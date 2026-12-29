<?php

namespace App\Modules\Integrations\Moodle\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Actions\SuspendMembership;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Departments\Models\Department;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Moodle\Data\ImportReport;
use App\Modules\Integrations\Moodle\Enums\MoodleRecordKind;
use App\Modules\Integrations\Moodle\Services\ImportedRecords;
use App\Modules\Integrations\Moodle\Services\MoodleSource;
use App\Modules\Roles\Enums\TrainingRoleSource;
use App\Modules\Roles\Models\TrainingRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Companies, departments, people and who works where. Manager rights are not taken over: the
 * Marketplace decides who is admin when they sign in.
 */
class ImportPeople
{
    /** How the Marketplace writes a practice into Moodle's company code. */
    private const array CODES = ['TEHR' => MarketplacePartner::TalkEhr, 'CC' => MarketplacePartner::CareCloud, 'MP' => MarketplacePartner::Marketplace];

    public function __construct(
        private readonly MoodleSource $moodle,
        private readonly ImportedRecords $records,
        private readonly SuspendMembership $suspend,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(ImportReport $report): void
    {
        $this->companies($report);
        $this->departments($report);
        $this->users($report);
        $this->members($report);
    }

    private function companies(ImportReport $report): void
    {
        foreach ($this->moodle->table('company')->orderBy('id')->get(['id', 'name', 'code', 'suspended']) as $row) {
            [$partner, $practiceId] = $this->practice((string) $row->code);
            $sameCompany = fn (): ?Company => $practiceId === null ? null : Company::query()->where('partner', $partner)->where('external_practice_id', $practiceId)->first();
            $known = $this->records->find(MoodleRecordKind::Company, $row->id);

            if ($known === null) {
                // Its people may have come through the Marketplace already.
                $company = $sameCompany() ?? $this->createCompany($row, $partner, $practiceId, $report);
                $this->records->remember(MoodleRecordKind::Company, $row->id, $company->id);
            } elseif ($practiceId !== null && ($company = Company::query()->findOrFail($known))->external_practice_id === null) {
                if ($sameCompany() !== null) {
                    $report->note("{$row->name}: its practice {$row->code} is already in the LMS as a separate company. The two were left as they are.");

                    continue;
                }

                $company->forceFill(['partner' => $partner, 'external_practice_id' => $practiceId])->save();
                $this->audit->record(AuditAction::CompanyChanged, $company, $company->id, before: ['external_practice_id' => null], after: ['partner' => $partner->value, 'external_practice_id' => $practiceId]);
                $report->count('Practices linked to the Marketplace');
            }
        }

        $unlinked = Company::query()->whereNull('external_practice_id')->count();

        if ($unlinked > 0) {
            $report->note("{$unlinked} practices have no Marketplace practice code in Moodle. Their people cannot sign in to them until a later import finds one.");
        }
    }

    private function createCompany(object $row, ?MarketplacePartner $partner, ?string $practiceId, ImportReport $report): Company
    {
        $company = (new Company)->forceFill([
            'name' => MoodleSource::text($row->name),
            'slug' => Str::limit(Str::slug($row->name) ?: 'practice', 200, '').'-'.Str::lower(Str::random(8)),
            // Means nothing without a practice ID.
            'partner' => $partner ?? MarketplacePartner::Marketplace,
            'external_practice_id' => $practiceId,
            'status' => $row->suspended ? CompanyStatus::Suspended : CompanyStatus::Active,
        ]);
        $company->save();
        $this->audit->record(AuditAction::CompanyCreated, $company, $company->id, after: ['moodle_id' => $row->id, 'external_practice_id' => $practiceId]);
        $report->count('Practices');

        return $company;
    }

    /** @return array{MarketplacePartner|null, string|null} */
    private function practice(string $code): array
    {
        return preg_match('/\A(TEHR|CC|MP)-(\S{1,200})\z/', trim($code), $match) === 1 ? [self::CODES[$match[1]], $match[2]] : [null, null];
    }

    private function departments(ImportReport $report): void
    {
        // The one without a parent stands for the whole company.
        foreach ($this->moodle->table('department')->where('parent', '>', 0)->orderBy('parent')->orderBy('id')->get() as $row) {
            $companyId = $this->records->find(MoodleRecordKind::Company, $row->company);

            if ($companyId === null || $this->records->find(MoodleRecordKind::Department, $row->id) !== null) {
                continue;
            }

            $department = (new Department)->forceFill(['company_id' => $companyId, 'parent_id' => $this->records->find(MoodleRecordKind::Department, $row->parent), 'name' => MoodleSource::text($row->name)]);
            $department->save();
            $this->records->remember(MoodleRecordKind::Department, $row->id, $department->id);
            $report->count('Departments');
        }
    }

    private function users(ImportReport $report): void
    {
        $needed = $this->moodle->table('company_users')->pluck('userid')->concat($this->moodle->table('local_iomad_track')->distinct()->pluck('userid'))->flip();
        $identities = ExternalIdentity::query()->where('provider', ExternalIdentity::MARKETPLACE)->pluck('user_id', 'external_user_id')->all();
        $linked = array_flip($identities);

        foreach ($this->moodle->table('user')->orderBy('id')->get(['id', 'username', 'idnumber', 'firstname', 'lastname', 'email', 'deleted']) as $row) {
            if (! $needed->has($row->id)) {
                continue;
            }

            $marketplaceId = $this->marketplaceId($row);
            $userId = $this->records->find(MoodleRecordKind::User, $row->id);

            if ($userId === null) {
                $userId = ($marketplaceId === null ? null : $identities[$marketplaceId] ?? null) ?? $this->createUser($row, $report);
                $this->records->remember(MoodleRecordKind::User, $row->id, $userId);
            }

            if ($marketplaceId === null || isset($linked[$userId])) {
                continue;
            }

            if (isset($identities[$marketplaceId])) {
                $report->note("Moodle user {$row->id} belongs to Marketplace user {$marketplaceId}, who already has another account in the LMS. Their Moodle records stay separate.");

                continue;
            }

            (new ExternalIdentity)->forceFill(['user_id' => $userId, 'provider' => ExternalIdentity::MARKETPLACE, 'external_user_id' => $marketplaceId, 'external_email' => $this->email($row)])->save();
            [$identities[$marketplaceId], $linked[$userId]] = [$userId, $marketplaceId];
            $report->count('People linked to their Marketplace account');
        }
    }

    private function createUser(object $row, ImportReport $report): int
    {
        $user = new User(['name' => Str::limit(MoodleSource::text($row->firstname.' '.$row->lastname) ?: 'Unknown', 255, ''), 'email' => $this->email($row)]);
        $user->save();
        $report->count('People');

        return $user->id;
    }

    /** Moodle hides the address of a deleted account in its user name, followed by the time. */
    private function email(object $row): string
    {
        $email = $row->deleted ? preg_replace('/\.\d{9,}\z/', '', $row->username) : $row->email;

        return Str::lower(trim($email !== '' ? $email : $row->username));
    }

    /**
     * The Marketplace marks the accounts that belong to its users in two places. Anything less is
     * no proof, and an email address never is.
     */
    private function marketplaceId(object $row): ?string
    {
        return ! $row->deleted && ctype_digit((string) $row->idnumber) && $row->username === 'mp_'.$row->idnumber ? $row->idnumber : null;
    }

    private function members(ImportReport $report): void
    {
        $users = $this->moodle->table('user')->get(['id', 'deleted', 'suspended', 'timecreated'])->keyBy('id');
        $places = [];

        foreach ($this->moodle->table('company_users')->orderBy('id')->get(['companyid', 'userid', 'departmentid', 'suspended']) as $row) {
            $place = &$places[$row->companyid.'/'.$row->userid];
            $place['works'] = ($place['works'] ?? false) || ! $row->suspended;
            $place['departments'][] = $row->departmentid;
            unset($place);
        }

        // Training for a practice that the person has left since.
        foreach ($this->moodle->table('local_iomad_track')->distinct()->get(['companyid', 'userid']) as $row) {
            $places[$row->companyid.'/'.$row->userid] ??= ['works' => false, 'departments' => []];
        }

        $roleId = $this->unknownRole()->id;

        foreach ($places as $key => $place) {
            [$companyId, $userId] = array_map(intval(...), explode('/', $key));
            [$company, $user, $account] = [$this->records->find(MoodleRecordKind::Company, $companyId), $this->records->find(MoodleRecordKind::User, $userId), $users->get($userId)];

            if ($company === null || $user === null) {
                $report->count('Skipped: places in a company or of a person that Moodle no longer has');

                continue;
            }

            $member = CompanyMember::query()->where('company_id', $company)->where('user_id', $user)->first();

            if ($member === null) {
                $member = (new CompanyMember)->forceFill([
                    'company_id' => $company, 'user_id' => $user, 'training_role_id' => $roleId, 'role_source' => TrainingRoleSource::Import,
                    'has_arrived' => false, 'joined_at' => MoodleSource::time($account->timecreated) ?? now(),
                ]);
                $member->save();
                $report->count('Memberships');
            }

            // Once people sign in here, the LMS decides about them.
            if (! $member->has_arrived && $member->isActive() && (! $place['works'] || $account->deleted || $account->suspended)) {
                $this->suspend->handle($member, SuspensionReason::RemovedByCompany);
                $report->count('Memberships that had ended, now suspended');
            }

            foreach (array_filter(array_map(fn (int $id): ?int => $this->records->find(MoodleRecordKind::Department, $id), $place['departments'])) as $departmentId) {
                DB::table('department_members')->insertOrIgnore(['company_id' => $company, 'department_id' => $departmentId, 'company_member_id' => $member->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** Moodle does not know anyone's job. Nobody can choose this one; it goes when the person signs in. */
    private function unknownRole(): TrainingRole
    {
        return TrainingRole::query()->firstOrCreate(['key' => 'from_moodle'], ['name' => 'Not known yet', 'is_active' => false]);
    }
}
