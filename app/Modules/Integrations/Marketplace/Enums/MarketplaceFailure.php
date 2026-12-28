<?php

namespace App\Modules\Integrations\Marketplace\Enums;

enum MarketplaceFailure: string
{
    case NotConfigured = 'not_configured';
    case NoConnection = 'no_connection';
    case ServerError = 'server_error';
    case TooManyRequests = 'too_many_requests';

    /** Our credentials or permissions are wrong. */
    case NotAuthorized = 'not_authorized';
    case UnexpectedStatus = 'unexpected_status';

    /** The answer does not follow the agreed format. */
    case InvalidResponse = 'invalid_response';

    /** Parts of a list are missing, so it says nothing about what is not in it. */
    case IncompleteList = 'incomplete_list';

    /** Whether the same request may work later without anybody fixing something. */
    public function isTemporary(): bool
    {
        return in_array($this, [self::NoConnection, self::ServerError, self::TooManyRequests, self::IncompleteList], true);
    }
}
