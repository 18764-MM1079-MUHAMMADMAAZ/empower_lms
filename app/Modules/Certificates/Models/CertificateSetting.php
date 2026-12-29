<?php

namespace App\Modules\Certificates\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row for the whole LMS, changed on the page Certificates of the platform admins. */
class CertificateSetting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['public_verification' => 'boolean'];
    }

    /** What is in force. Until someone saves the page, that is the value of the configuration. */
    public static function current(): self
    {
        return self::query()->oldest('id')->first()
            ?? (new self)->forceFill(['public_verification' => (bool) config('certificates.public_verification'), 'standard_design_id' => null]);
    }

    /** @return BelongsTo<CertificateDesign, $this> */
    public function standardDesign(): BelongsTo
    {
        return $this->belongsTo(CertificateDesign::class, 'standard_design_id');
    }
}
