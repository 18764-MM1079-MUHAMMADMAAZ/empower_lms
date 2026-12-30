<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\Roles\Services\PlatformAccess;

class ReportAccess
{
    public function __construct(private readonly PlatformAccess $platform, private readonly CompanyAccess $access, private readonly PeopleAccess $people) {}

    /**
     * @param  int|null  $companyId  null for all companies together
     * @return list<ReportKind> empty when this person may not see any
     */
    public function kinds(User $user, ?int $companyId): array
    {
        if ($companyId === null) {
            return $this->platform->allows($user, PlatformPermission::Reports) ? ReportKind::cases() : [];
        }

        $kinds = array_filter(ReportKind::cases(), fn (ReportKind $kind): bool => ! $kind->isForPlatform());

        return array_values(match (true) {
            $this->access->allows($user, $companyId, CompanyPermission::ViewReports) => $kinds,
            $this->people->seesAny($user, $companyId) => array_filter($kinds, fn (ReportKind $kind): bool => ! $kind->isForWholeCompany()),
            default => [],
        });
    }

    /** @return list<int>|null the departments whose people someone sees in reports; null for everyone */
    public function departments(User $user, ?int $companyId): ?array
    {
        return $companyId === null || $this->access->allows($user, $companyId, CompanyPermission::ViewReports) || $this->access->allows($user, $companyId, CompanyPermission::ViewMembers)
            ? null : $this->people->managedDepartments($user, $companyId);
    }

    /** Only the person who asked for the file, and only while they may still see all that is in it. */
    public function canOpen(User $user, ReportExport $export): bool
    {
        if ($export->user_id !== $user->id || ! $export->isReady() || ! in_array($export->kind, $this->kinds($user, $export->company_id), true)) {
            return false;
        }

        $now = $this->departments($user, $export->company_id);

        return $now === null || ($export->department_ids !== null && array_diff($export->department_ids, $now) === []);
    }
}
