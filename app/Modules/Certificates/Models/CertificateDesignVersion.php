<?php

namespace App\Modules\Certificates\Models;

use App\Modules\Certificates\Data\CertificateLayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Never changed, because certificates that were issued with it must keep their look. */
class CertificateDesignVersion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['layout' => 'array'];
    }

    protected static function booted(): void
    {
        $refuse = fn (): never => throw new LogicException('A version of a certificate design cannot be changed.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /** @return BelongsTo<CertificateDesign, $this> */
    public function design(): BelongsTo
    {
        return $this->belongsTo(CertificateDesign::class, 'certificate_design_id');
    }

    public function layout(): CertificateLayout
    {
        return CertificateLayout::from($this->layout);
    }
}
