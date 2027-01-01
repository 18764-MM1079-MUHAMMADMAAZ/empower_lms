<?php

namespace App\Modules\Badges\Enums;

/** What learners can earn. EarnedBadges decides who has one, and since when. */
enum Badge: string
{
    case FirstLesson = 'first-lesson';
    case FirstCourse = 'first-course';
    case Graduate = 'graduate';
    case FirstTry = 'first-try';
    case FullMarks = 'full-marks';
    case SameDay = 'same-day';
    case AheadOfTime = 'ahead-of-time';
    case WellRead = 'well-read';
    case HighFive = 'high-five';
    case Refreshed = 'refreshed';

    /** Different courses for HighFive. */
    public const int COURSES = 5;

    /** Days before the due date for AheadOfTime. */
    public const int DAYS_EARLY = 7;

    public function label(): string
    {
        return match ($this) {
            self::FirstLesson => 'Off to a Start',
            self::FirstCourse => 'Course Complete',
            self::Graduate => 'Graduate',
            self::FirstTry => 'Right First Time',
            self::FullMarks => 'Full Marks',
            self::SameDay => 'Lightning Fast',
            self::AheadOfTime => 'Ahead of Time',
            self::WellRead => 'Well Read',
            self::HighFive => 'High Five',
            self::Refreshed => 'Always Current',
        };
    }

    /** For those who have it. */
    public function praise(): string
    {
        return match ($this) {
            self::FirstLesson => 'Every course begins with one lesson. You finished your first.',
            self::FirstCourse => 'Nice work! You finished your first course.',
            self::Graduate => 'One for the wall. You earned your first certificate.',
            self::FirstTry => 'You were well prepared and passed a quiz on your first attempt.',
            self::FullMarks => 'Not a single mistake. You scored 100% in a quiz.',
            self::SameDay => 'No waiting around. You finished a course on the day you got it.',
            self::AheadOfTime => 'You finished a course at least a week before it was due.',
            self::WellRead => 'You read a policy of your practice and confirmed it.',
            self::HighFive => 'You keep on learning. You finished five different courses.',
            self::Refreshed => 'Your knowledge stays fresh. You took a course again and finished it.',
        };
    }

    /** For those who do not have it yet. */
    public function task(): string
    {
        return match ($this) {
            self::FirstLesson => 'Finish your first lesson.',
            self::FirstCourse => 'Finish your first course.',
            self::Graduate => 'Finish a course that gives a certificate.',
            self::FirstTry => 'Pass a quiz on your first attempt.',
            self::FullMarks => 'Score 100% in a quiz.',
            self::SameDay => 'Finish a course on the day you get it.',
            self::AheadOfTime => 'Finish a course at least a week before it is due.',
            self::WellRead => 'Read a policy and confirm it.',
            self::HighFive => 'Finish five different courses.',
            self::Refreshed => 'Finish a course again when it is time to renew it.',
        };
    }

    /** Drawn on 24 by 24, only lines. */
    public function drawing(): string
    {
        return match ($this) {
            self::FirstLesson => 'M5 22V3M5 4h13l-3 4.500 3 4.500H5',
            self::FirstCourse => 'M12 6v14M12 6c-2-1.500-5-2-9-2v14c4 0 7 .5 9 2 2-1.500 5-2 9-2V4c-4 0-7 .5-9 2z',
            self::Graduate => 'M2 9l10-5 10 5-10 5zM6 11.500V17c3 2.500 9 2.500 12 0v-5.500M22 9v6',
            self::FirstTry => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 12h.01',
            self::FullMarks => 'M12 2.500l2.900 6 6.600.9-4.800 4.600 1.200 6.500-5.900-3.200-5.900 3.200 1.200-6.500L2.500 9.400l6.600-.9z',
            self::SameDay => 'M13 2 4 14h7l-1 8 9-12h-7z',
            self::AheadOfTime => 'M3 5h18v16H3zM3 10h18M8 3v4M16 3v4M8.500 15.500l2.500 2.500 4.500-5',
            self::WellRead => 'M14 3H6v18h12V7zM14 3v4h4M9 12h6M9 16h6',
            self::HighFive => 'M12 3 2 8l10 5 10-5zM2 12.500l10 5 10-5M2 17l10 5 10-5',
            self::Refreshed => 'M20 11a8 8 0 0 0-14.500-3.500L3 10M3 4v6h6M4 13a8 8 0 0 0 14.500 3.500L21 14M21 20v-6h-6',
        };
    }
}
