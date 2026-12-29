<?php

namespace App\Modules\Policies\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Someone confirmed that they have read this version. It is a record and never changes. */
class PolicyAcceptance extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        $refuse = fn (): never => throw new LogicException('A confirmation cannot be changed.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /** @return BelongsTo<PolicyVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(PolicyVersion::class, 'policy_version_id');
    }
}
