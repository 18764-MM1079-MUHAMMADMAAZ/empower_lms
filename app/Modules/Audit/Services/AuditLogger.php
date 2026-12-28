<?php

namespace App\Modules\Audit\Services;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/** Call it inside the transaction of the change, so that neither exists without the other. */
class AuditLogger
{
    /**
     * @param  User|null  $actor  null when the system or the server console did it
     * @param  array<string, mixed>|null  $before  only the fields that matter; never tokens or secrets
     * @param  array<string, mixed>|null  $after
     */
    public function record(AuditAction $action, Model $subject, ?int $companyId = null, ?User $actor = null, ?array $before = null, ?array $after = null): void
    {
        (new AuditLog)->forceFill([
            'actor_id' => $actor?->id,
            'company_id' => $companyId,
            'action' => $action,
            'subject_type' => class_basename($subject),
            'subject_id' => $subject->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ])->save();
    }
}
