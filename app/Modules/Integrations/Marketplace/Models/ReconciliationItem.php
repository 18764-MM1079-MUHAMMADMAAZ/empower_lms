<?php

namespace App\Modules\Integrations\Marketplace\Models;

use App\Modules\Companies\Models\Company;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReconciliationItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['change' => ReconciliationChange::class, 'is_unresolved' => 'boolean'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
