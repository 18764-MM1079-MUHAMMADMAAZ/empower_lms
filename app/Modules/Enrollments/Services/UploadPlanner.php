<?php

namespace App\Modules\Enrollments\Services;

use App\Modules\Companies\Actions\InviteMember;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Data\PlannedRow;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Enums\UploadOutcome;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Roles\Enums\TrainingRoleKey;
use App\Modules\Roles\Services\PartnerTrainingRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Decides what an upload does with each row. The report and the upload itself both use it, so they agree. */
class UploadPlanner
{
    public function __construct(private readonly PartnerTrainingRole $roles) {}

    /**
     * @param  list<array{line: int, name: string, email: string, role: string}>  $rows
     * @param  Collection<int, Course>  $courses  what the practice can use now
     * @return list<PlannedRow>
     */
    public function plan(Company $company, array $rows, Collection $courses): array
    {
        $rows = array_map(fn (array $row): array => ['email' => Str::lower(trim($row['email']))] + $row, $rows);
        $emails = array_column($rows, 'email');
        $members = $company->members()->with(['user', 'trainingRole'])->whereHas('user', fn (Builder $user) => $user->whereIn('email', $emails))->get()
            ->groupBy(fn (CompanyMember $member): string => Str::lower($member->user->email));
        $invitations = $company->invitations()->with(['courses', 'trainingRole'])->where('status', InvitationStatus::Open)->whereIn('email', $emails)->get()
            ->keyBy(fn (Invitation $invitation): string => Str::lower($invitation->email));
        $had = Enrollment::query()->whereIn('company_member_id', $members->flatten()->pluck('id'))->whereIn('course_id', $courses->modelKeys())
            ->whereNot('status', EnrollmentStatus::Withdrawn)->get(['company_member_id', 'course_id'])->groupBy('company_member_id');
        $lines = [];
        $plan = [];

        foreach ($rows as $row) {
            $role = $this->role($row['role']);
            $problem = $this->problem($row, $role, $lines[$row['email']] ?? null);
            $lines[$row['email']] ??= $row['line'];
            $found = $members->get($row['email']) ?? new Collection;
            $member = $found->first();
            $invitation = $member === null ? $invitations->get($row['email']) : null;

            if ($problem === null && $found->count() > 1) {
                $problem = 'Several people in your practice have this email. Enroll them on the Enrollments page.';
            } elseif ($problem === null && $member?->isActive() === false) {
                $problem = 'This person is suspended in your practice. Lift the suspension first or remove the row.';
            }

            $outcome = match (true) {
                $problem !== null => UploadOutcome::Error,
                $member !== null => $courses->whereNotIn('id', $had->get($member->id)?->pluck('course_id') ?? [])->isNotEmpty() ? UploadOutcome::Enroll : UploadOutcome::Nothing,
                $invitation !== null => ! $invitation->isUsable() || $courses->whereNotIn('id', $invitation->courses->modelKeys())->isNotEmpty() ? UploadOutcome::InviteAgain : UploadOutcome::Nothing,
                default => UploadOutcome::Invite,
            };

            $plan[] = new PlannedRow($row['line'], $row['name'], $row['email'], $outcome, $role, $problem ?? $this->note($member ?? $invitation, $role), $member, $invitation);
        }

        return $plan;
    }

    /** @param  array{line: int, name: string, email: string, role: string}  $row */
    private function problem(array $row, ?TrainingRoleKey $role, ?int $earlierLine): ?string
    {
        return match (true) {
            $row['name'] === '' => 'The name is missing.',
            mb_strlen($row['name']) > 255 => 'The name is too long.',
            str_starts_with($row['name'], '=') => 'The name is a formula. Type the name itself.',
            $row['email'] === '' => 'The email address is missing.',
            Validator::make($row, ['email' => [InviteMember::EMAIL_RULE, 'max:255']])->fails() => 'This is not a valid email address.',
            $earlierLine !== null => "Row {$earlierLine} has the same email address.",
            $role === null => 'The training role must be '.collect($this->roles->choices())->map->label()->join(', ', ' or ').'.',
            default => null,
        };
    }

    private function note(CompanyMember|Invitation|null $existing, ?TrainingRoleKey $role): string
    {
        if ($existing === null) {
            return '';
        }

        $note = $existing instanceof CompanyMember ? 'Already in your practice.' : 'Already invited.';
        $current = $existing->trainingRole;

        return $current === null || $current->key === $role?->value ? $note : "{$note} Keeps the training role {$current->name}.";
    }

    private function role(string $text): ?TrainingRoleKey
    {
        $text = preg_replace('/[^a-z]/', '', Str::lower($text));

        foreach ($this->roles->choices() as $role) {
            if (in_array($text, [preg_replace('/[^a-z]/', '', $role->value), preg_replace('/[^a-z]/', '', Str::lower($role->label()))], true)) {
                return $role;
            }
        }

        return $text === 'nursepractitioner' ? TrainingRoleKey::NursePractitioner : null;
    }
}
