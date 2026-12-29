<?php

namespace App\Modules\Courses\Enums;

use App\Modules\Scorm\Services\ContentHost;

enum LessonType: string
{
    case Text = 'text';
    case Video = 'video';
    case VideoLink = 'video_link';
    case Pdf = 'pdf';
    case Document = 'document';
    case Quiz = 'quiz';
    case Session = 'session';
    case Scorm = 'scorm';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Video => 'Video file (MP4)',
            self::VideoLink => 'Video on YouTube or Vimeo',
            self::Pdf => 'PDF',
            self::Document => 'Word, Excel or PowerPoint file',
            self::Quiz => 'Quiz',
            self::Session => 'Classroom or webinar',
            self::Scorm => 'SCORM package (ZIP)',
        };
    }

    /** For learners, who need not know where the content is kept. */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Video, self::VideoLink => 'Video',
            self::Pdf => 'PDF',
            self::Document => 'File to download',
            self::Quiz => 'Quiz',
            self::Session => 'Classroom or webinar',
            self::Scorm => 'Interactive lesson',
        };
    }

    /**
     * What an editor can choose for a new lesson.
     *
     * @return list<self>
     */
    public static function offered(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type !== self::Scorm || app(ContentHost::class)->isSetUp()));
    }

    /** Whether learners finish it by saying so. A quiz is passed, a trainer notes who came to a session, and a package reports it. */
    public function isFinishedByLearner(): bool
    {
        return ! in_array($this, [self::Quiz, self::Session, self::Scorm], true);
    }

    public function hasFile(): bool
    {
        return in_array($this, [self::Video, self::Pdf, self::Document], true);
    }

    public function maxMegabytes(): int
    {
        return config(match ($this) {
            self::Video => 'courses.max_video_mb',
            self::Scorm => 'courses.max_package_mb',
            default => 'courses.max_document_mb',
        });
    }

    /** What the file dialog offers. It is a help, not a check. */
    public function accept(): string
    {
        return match ($this) {
            self::Video => '.mp4',
            self::Pdf => '.pdf',
            self::Document => '.docx,.xlsx,.pptx',
            self::Scorm => '.zip',
            default => '',
        };
    }
}
