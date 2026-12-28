<?php

namespace App\Modules\Integrations\Marketplace\Exceptions;

use App\Modules\Integrations\Marketplace\Enums\ProvisioningRefusal;
use RuntimeException;

/** Thrown inside the transaction, so that a refusal leaves no half-made account or company. */
class ProvisioningRefused extends RuntimeException
{
    public function __construct(public readonly ProvisioningRefusal $refusal)
    {
        parent::__construct($refusal->value);
    }
}
