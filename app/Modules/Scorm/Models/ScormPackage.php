<?php

namespace App\Modules\Scorm\Models;

use App\Modules\Courses\Models\Lesson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The unpacked files of a lesson that was made elsewhere. They leave only through PackageController. */
class ScormPackage extends Model
{
    protected $hidden = ['folder'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['passing_score' => 'float'];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** The first page, relative to the files of the package. */
    public function launchUrl(): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $this->launch_path))).$this->launch_query;
    }
}
