<?php

namespace App\Models;

use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\ExternalIdentity;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use LogicException;
use Spatie\Permission\Traits\HasRoles;

/**
 * A person. They sign in through the Marketplace, so there is no password or "remember me".
 * Ask CompanyAccess what they may do in a company, not the role methods of this model.
 */
#[Fillable(['name', 'email'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected $rememberTokenName = '';

    protected $attributes = ['status' => 'active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => UserStatus::class,
            'last_login_at' => 'datetime',
            'tours_seen' => 'array',
        ];
    }

    /** Training records belong to people, so a user is blocked instead. */
    public function delete(): never
    {
        throw new LogicException('Users are never deleted. Block them instead.');
    }

    /** Laravel reads this when signing someone in; null means there is no password to check. */
    public function getAuthPassword(): ?string
    {
        return null;
    }

    /** @return HasMany<ExternalIdentity, $this> */
    public function externalIdentities(): HasMany
    {
        return $this->hasMany(ExternalIdentity::class);
    }

    /** @return HasMany<CompanyMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }
}
