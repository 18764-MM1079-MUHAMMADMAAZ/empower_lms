<?php

namespace App\Modules\Courses\Models;

use App\Modules\Courses\Data\VideoLink;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Scorm\Models\ScormPackage;
use Database\Factories\LessonFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Always complete: ManageContent saves a lesson only together with its text, video, file or questions. */
#[UseFactory(LessonFactory::class)]
class Lesson extends Model
{
    /** @use HasFactory<LessonFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => LessonType::class, 'is_required' => 'boolean'];
    }

    public function videoLink(): ?VideoLink
    {
        return $this->embed_id === null ? null : VideoLink::stored($this->embed_host, $this->embed_id, $this->embed_key);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<CourseSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'course_section_id');
    }

    /** @return HasOne<Quiz, $this> */
    public function quiz(): HasOne
    {
        return $this->hasOne(Quiz::class);
    }

    /** @return HasOne<ScormPackage, $this> */
    public function package(): HasOne
    {
        return $this->hasOne(ScormPackage::class);
    }

    /** @return HasOne<LessonFile, $this> */
    public function file(): HasOne
    {
        return $this->hasOne(LessonFile::class);
    }
}
