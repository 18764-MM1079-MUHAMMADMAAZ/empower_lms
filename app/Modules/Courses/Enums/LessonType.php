<?php

namespace App\Modules\Courses\Enums;

enum LessonType: string
{
    case Text = 'text';
    case Video = 'video';
    case VideoLink = 'video_link';
    case Pdf = 'pdf';
    case Document = 'document';
    case Quiz = 'quiz';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Video => 'Video file (MP4)',
            self::VideoLink => 'Video on YouTube or Vimeo',
            self::Pdf => 'PDF',
            self::Document => 'Word, Excel or PowerPoint file',
            self::Quiz => 'Quiz',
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
        };
    }

    public function hasFile(): bool
    {
        return in_array($this, [self::Video, self::Pdf, self::Document], true);
    }

    public function maxMegabytes(): int
    {
        return config($this === self::Video ? 'courses.max_video_mb' : 'courses.max_document_mb');
    }

    /** What the file dialog offers. It is a help, not a check. */
    public function accept(): string
    {
        return match ($this) {
            self::Video => '.mp4',
            self::Pdf => '.pdf',
            self::Document => '.docx,.xlsx,.pptx',
            default => '',
        };
    }
}
