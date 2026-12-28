<?php

namespace App\Modules\Companies\Models;

use App\Models\User;
use App\Modules\Companies\Enums\SuspensionReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One reason a membership is, or was, suspended. Ended rows stay as history. */
#[Fillable(['reason', 'started_by', 'ended_by', 'started_at', 'ended_at'])]
class MembershipSuspension extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => SuspensionReason::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> empty when the system did it */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return BelongsTo<User, $this> */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    /** @return BelongsTo<CompanyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(CompanyMember::class, 'company_member_id');
    }
}
