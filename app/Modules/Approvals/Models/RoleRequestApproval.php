<?php

namespace App\Modules\Approvals\Models;

use App\Models\User;
use App\Modules\Approvals\Enums\RoleRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Who decided a request, and how. Append-only; database triggers refuse changes as well. */
class RoleRequestApproval extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['decision' => RoleRequestStatus::class];
    }

    protected static function booted(): void
    {
        $refuse = fn (): never => throw new LogicException('Role decisions cannot be changed.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
