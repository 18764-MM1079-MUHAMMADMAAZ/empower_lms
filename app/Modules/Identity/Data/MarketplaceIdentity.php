<?php

namespace App\Modules\Identity\Data;

use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Identity\Enums\SignInFailure;
use App\Modules\Identity\Exceptions\SignInFailed;

/**
 * Who the Marketplace says is signing in. The subject identifies the person; the email can change
 * and never links accounts. Nothing here decides whether they may use the LMS.
 */
final readonly class MarketplaceIdentity
{
    public function __construct(
        public string $subject,
        public string $name,
        public string $email,
        public bool $isStaff,
        public ?MarketplacePractice $practice,
        public ?string $partnerRole,
        public ?bool $partnerIsAdmin,
        public bool $isAdminOnRecord,
    ) {}

    /**
     * @param  array<string, mixed>  $claims  claims of a token that has already been verified
     *
     * @throws SignInFailed
     */
    public static function fromClaims(array $claims): self
    {
        $userType = $claims['empower_user_type'] ?? null;

        if (! in_array($userType, ['client', 'staff'], true)) {
            throw new SignInFailed(SignInFailure::MissingClaims, 'empower_user_type');
        }

        $email = strtolower(self::text($claims, 'email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new SignInFailed(SignInFailure::MissingClaims, 'email');
        }

        $isStaff = $userType === 'staff';
        $partnerRole = $claims['partner_role'] ?? null;
        $partnerIsAdmin = $claims['partner_is_admin'] ?? null;

        return new self(
            subject: self::text($claims, 'sub'),
            name: self::text($claims, 'name'),
            email: $email,
            isStaff: $isStaff,
            practice: $isStaff ? null : self::practice($claims['practice'] ?? null),
            partnerRole: is_string($partnerRole) && trim($partnerRole) !== '' ? trim($partnerRole) : null,
            partnerIsAdmin: is_bool($partnerIsAdmin) ? $partnerIsAdmin : null,
            isAdminOnRecord: ($claims['is_admin_on_record'] ?? false) === true,
        );
    }

    /** @return list<string> in lower case; CareCloud can send several jobs at once */
    public function partnerJobs(): array
    {
        return array_values(array_filter(array_map(fn (string $job): string => mb_strtolower(trim($job)), explode(',', (string) $this->partnerRole))));
    }

    /**
     * Plain data for the session, which holds no PHP objects. Read it back with fromClaims().
     *
     * @return array<string, mixed>
     */
    public function toClaims(): array
    {
        return [
            'sub' => $this->subject,
            'name' => $this->name,
            'email' => $this->email,
            'empower_user_type' => $this->isStaff ? 'staff' : 'client',
            'practice' => $this->practice === null ? null : [
                'partner' => $this->practice->partner->value,
                'id' => $this->practice->id,
                'name' => $this->practice->name,
                'state' => $this->practice->state,
            ],
            'partner_role' => $this->partnerRole,
            'partner_is_admin' => $this->partnerIsAdmin,
            'is_admin_on_record' => $this->isAdminOnRecord,
        ];
    }

    /** @throws SignInFailed */
    private static function practice(mixed $claim): MarketplacePractice
    {
        $partner = is_array($claim) && is_string($claim['partner'] ?? null) ? MarketplacePartner::tryFrom($claim['partner']) : null;

        if ($partner === null) {
            throw new SignInFailed(SignInFailure::MissingClaims, 'practice.partner');
        }

        $state = $claim['state'] ?? null;

        return new MarketplacePractice(
            partner: $partner,
            id: self::text($claim, 'id'),
            name: self::text($claim, 'name'),
            state: is_string($state) && preg_match('/\A[A-Z]{2}\z/', $state) === 1 ? $state : null,
        );
    }

    /**
     * @param  array<string, mixed>  $claims
     *
     * @throws SignInFailed
     */
    private static function text(array $claims, string $key): string
    {
        $value = $claims[$key] ?? null;

        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 255) {
            throw new SignInFailed(SignInFailure::MissingClaims, $key);
        }

        return trim($value);
    }
}
