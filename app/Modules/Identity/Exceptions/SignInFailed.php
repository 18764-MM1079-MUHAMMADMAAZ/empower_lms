<?php

namespace App\Modules\Identity\Exceptions;

use App\Modules\Identity\Enums\SignInFailure;
use RuntimeException;

/** The detail goes to the log, so it must never hold a token, code, secret or personal data. */
class SignInFailed extends RuntimeException
{
    public function __construct(public readonly SignInFailure $failure, public readonly string $detail = '')
    {
        parent::__construct($failure->value);
    }
}
