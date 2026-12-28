<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Roles\Enums\CompanyPermission;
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
            return $this->platform->isAdmin($user) ? ReportKind::cases() : [];
        }

        $kinds = array_filter(ReportKind::cases(), fn (ReportKind $kind): bool => ! $kind->isForPlatform());

        return array_values(match (true) {
            $this->access->allows($user, $companyId, CompanyPermission::ViewReports) => $kinds,
            $this->people->seesAny($user, $companyId) => array_filter($kinds, fn (ReportKind $kind): bool => ! $kind->isForWholeCompany()),
            default => [],
        });
    }
}
