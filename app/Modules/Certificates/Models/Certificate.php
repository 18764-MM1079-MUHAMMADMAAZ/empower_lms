<?php

namespace App\Modules\Certificates\Models;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Models\Enrollment;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Issued once and never changed. It stays valid when the person, the practice or its package is suspended. */
class Certificate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'issued_at' => 'datetime', 'expires_on' => 'date'];
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->toDateString() < LocalTime::today();
    }

    protected static function booted(): void
    {
        $refuse = fn (): never => throw new LogicException('A certificate cannot be changed.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** @return BelongsTo<CertificateDesignVersion, $this> null for the designs that are built in */
    public function designVersion(): BelongsTo
    {
        return $this->belongsTo(CertificateDesignVersion::class, 'certificate_design_version_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
