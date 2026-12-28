<?php

namespace App\Modules\Entitlements\Exceptions;

use RuntimeException;

/** An entitlement never moves between companies, so this points to wrong data and needs a person. */
class EntitlementBelongsToAnotherCompany extends RuntimeException {}
