<?php

namespace App\Modules\Courses\Data;

use App\Modules\Courses\Enums\LessonType;
use Illuminate\Http\UploadedFile;

/** What an editor filled in. Nothing in it has been checked yet; ManageContent does that. */
final readonly class LessonDraft
{
    /** @param  array<string, mixed>|null  $quiz  the quiz form, see QuizWriter */
    public function __construct(
        public LessonType $type,
        public string $title,
        public bool $isRequired = true,
        public ?string $body = null,
        public ?string $videoUrl = null,
        public ?UploadedFile $file = null,
        public ?array $quiz = null,
    ) {}
}
