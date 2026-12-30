<?php

namespace App\Modules\Roles\Models;

use App\Models\User;
use App\Modules\Roles\Enums\PlatformPermission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One period in which an Empower staff member may open some of the Platform pages. */
#[Fillable(['user_id', 'permissions', 'granted_by', 'revoked_by', 'granted_at', 'revoked_at'])]
class SubAdmin extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['permissions' => 'array', 'granted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return list<PlatformPermission> in the order of the menu; a page that no longer exists is left out */
    public function allowed(): array
    {
        return array_values(array_filter(PlatformPermission::cases(), fn (PlatformPermission $permission): bool => in_array($permission->value, $this->permissions, true)));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
