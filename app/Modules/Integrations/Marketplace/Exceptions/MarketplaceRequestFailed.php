<?php

namespace App\Modules\Integrations\Marketplace\Exceptions;

use App\Modules\Integrations\Marketplace\Enums\MarketplaceFailure;
use RuntimeException;

/** The detail names what was wrong, never the content of a response or a credential. */
class MarketplaceRequestFailed extends RuntimeException
{
    public function __construct(public readonly MarketplaceFailure $failure, string $detail = '')
    {
        parent::__construct('Marketplace request failed: '.$failure->value.($detail === '' ? '' : " ({$detail})"));
    }
}
