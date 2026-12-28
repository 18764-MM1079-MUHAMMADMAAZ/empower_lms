<?php

namespace App\Modules\Approvals\Models;

use App\Modules\Approvals\Enums\RoleRequestStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Roles\Enums\AccessRole;
use Database\Factories\RoleRequestFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A member's wish for a higher access role. It gives nothing until someone else approves it. */
#[UseFactory(RoleRequestFactory::class)]
class RoleRequest extends Model
{
    /** @use HasFactory<RoleRequestFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => AccessRole::class,
            'status' => RoleRequestStatus::class,
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<CompanyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(CompanyMember::class, 'company_member_id');
    }

    /** @return HasOne<RoleRequestApproval, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(RoleRequestApproval::class);
    }
}
