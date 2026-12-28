<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Database\Factories\ExternalIdentityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ties a user to their Marketplace user ID, which never changes. */
#[Fillable(['provider', 'external_user_id', 'external_email', 'is_staff', 'is_active', 'last_authenticated_at'])]
#[UseFactory(ExternalIdentityFactory::class)]
class ExternalIdentity extends Model
{
    /** @use HasFactory<ExternalIdentityFactory> */
    use HasFactory;

    public const MARKETPLACE = 'marketplace';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_staff' => 'boolean', 'is_active' => 'boolean', 'lms_access' => 'boolean', 'external_version' => 'integer', 'last_authenticated_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
