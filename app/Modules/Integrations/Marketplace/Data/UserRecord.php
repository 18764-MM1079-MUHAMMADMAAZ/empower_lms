<?php

namespace App\Modules\Integrations\Marketplace\Data;

use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;

/** The current state of one Marketplace user. */
final readonly class UserRecord
{
    use ReadsContract;

    public function __construct(
        public string $id,
        public bool $isActive,
        public bool $hasLmsAccess,
        public int $version,
        public ?string $name = null,
        public ?string $email = null,
    ) {}

    /** @throws MarketplaceRequestFailed */
    public static function fromArray(mixed $data): self
    {
        if (! is_array($data)) {
            self::invalid('user');
        }

        $status = self::text($data, 'status');
        $email = self::optionalText($data, 'email');
        $access = $data['lms_access'] ?? null;

        return new self(
            id: self::text($data, 'user_id'),
            isActive: in_array($status, ['active', 'inactive', 'deleted'], true) ? $status === 'active' : self::invalid('status'),
            // Nobody loses access because a field was forgotten, and nobody gets it that way.
            hasLmsAccess: is_bool($access) ? $access : self::invalid('lms_access'),
            version: self::version($data),
            name: self::optionalText($data, 'name'),
            email: $email === null || filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : self::invalid('email'),
        );
    }
}
