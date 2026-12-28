<?php

namespace App\Modules\Audit\Models;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Companies\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only. Database triggers refuse changes as well. Write with AuditLogger. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['action' => AuditAction::class, 'before' => 'array', 'after' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected static function booted(): void
    {
        $refuse = fn (): never => throw new LogicException('The audit log cannot be changed.');

        static::updating($refuse);
        static::deleting($refuse);
    }
}
