<?php

namespace App\Modules\Companies\Models;

use App\Models\User;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\InvitationStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Data\MarketplaceIdentity;
use App\Modules\Roles\Models\TrainingRole;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/** Lets one person join a company that already has members. Only a hash of its link is kept. */
#[UseFactory(InvitationFactory::class)]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    public const VALID_DAYS = 14;

    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvitationStatus::class,
            'last_sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        $invitation = self::query()->with(['company', 'trainingRole'])->where('token_hash', self::hash($token))->first();

        return $invitation?->isUsable() && $invitation->company->status === CompanyStatus::Active ? $invitation : null;
    }

    /**
     * The invitation this person can join their practice with: one made for them personally, or the
     * one whose link they opened in this browser.
     */
    public static function usableBy(MarketplaceIdentity $identity, ?int $openedId): ?self
    {
        if ($identity->practice === null) {
            return null;
        }

        return self::query()->with('trainingRole')
            ->where('status', InvitationStatus::Open)
            ->where('expires_at', '>', now())
            ->whereHas('company', fn (Builder $company) => $company
                ->where('partner', $identity->practice->partner)->where('external_practice_id', $identity->practice->id))
            ->where(fn (Builder $match) => $match
                ->where('external_user_id', $identity->subject)
                ->orWhere(fn (Builder $opened) => $opened->whereNull('external_user_id')->whereKey($openedId ?? 0)))
            ->orderByRaw('external_user_id is null')->first();
    }

    /** @param  Carbon|null  $at  when the person confirmed; finishing in the background can take longer */
    public function isUsable(?Carbon $at = null): bool
    {
        return $this->status === InvitationStatus::Open && $this->expires_at->isAfter($at ?? now());
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<TrainingRole, $this> */
    public function trainingRole(): BelongsTo
    {
        return $this->belongsTo(TrainingRole::class);
    }

    /** @return BelongsToMany<Course, $this> what the person is enrolled in when they join */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'invitation_courses')->withPivot('enrollment_batch_id')->orderBy('title');
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
