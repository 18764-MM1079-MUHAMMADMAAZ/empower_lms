<?php

namespace App\Modules\Audit\Models;

use App\Modules\Audit\Enums\AuditAction;
use Illuminate\Database\Eloquent\Model;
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

    protected static function booted(): void
    {
        $refuse = fn (): never => throw new LogicException('The audit log cannot be changed.');

        static::updating($refuse);
        static::deleting($refuse);
    }
}
