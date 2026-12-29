<?php

namespace App\Modules\Certificates\Models;

use App\Modules\Courses\Models\Course;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A look for certificates, made by Empower. What it looks like is in its versions. */
class CertificateDesign extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return HasMany<CertificateDesignVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CertificateDesignVersion::class);
    }

    /** @return HasOne<CertificateDesignVersion, $this> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(CertificateDesignVersion::class)->latestOfMany();
    }

    /** @return HasMany<Course, $this> */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }
}
