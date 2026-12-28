<?php

namespace App\Modules\Reports\Enums;

enum ReportKind: string
{
    case People = 'people';
    case Departments = 'departments';
    case Enrollments = 'enrollments';
    case Finished = 'finished';
    case Unfinished = 'unfinished';
    case QuizResults = 'quiz_results';
    case Certificates = 'certificates';
    case Roles = 'roles';
    case Suspensions = 'suspensions';
    case Packages = 'packages';
    case Companies = 'companies';
    case FailedSetups = 'failed_setups';
    case IntegrationErrors = 'integration_errors';

    public function label(): string
    {
        return match ($this) {
            self::People => 'People',
            self::Departments => 'Departments',
            self::Enrollments => 'Course enrollments',
            self::Finished => 'Finished courses',
            self::Unfinished => 'Unfinished courses',
            self::QuizResults => 'Quiz results',
            self::Certificates => 'Certificates',
            self::Roles => 'Roles',
            self::Suspensions => 'Suspensions',
            self::Packages => 'Training packages',
            self::Companies => 'Companies',
            self::FailedSetups => 'Failed account setups',
            self::IntegrationErrors => 'Marketplace connection errors',
        };
    }

    /** Which date the date filter is about, or null when the report has none. */
    public function dateLabel(): ?string
    {
        return match ($this) {
            self::People => 'Joined',
            self::Enrollments, self::Unfinished => 'Enrolled',
            self::Finished, self::Certificates => 'Finished',
            self::QuizResults => 'Handed in',
            self::Suspensions => 'Suspended',
            self::Packages => 'Starts',
            self::FailedSetups => 'Asked',
            self::IntegrationErrors => 'Happened',
            self::Departments, self::Roles, self::Companies => null,
        };
    }

    public function isAboutPeople(): bool
    {
        return in_array($this, [self::People, self::Enrollments, self::Finished, self::Unfinished, self::QuizResults, self::Certificates, self::Roles, self::Suspensions], true);
    }

    public function isAboutCourses(): bool
    {
        return in_array($this, [self::Enrollments, self::Finished, self::Unfinished, self::QuizResults, self::Certificates], true);
    }

    /** Only for the people who run the whole LMS. */
    public function isForPlatform(): bool
    {
        return in_array($this, [self::Companies, self::FailedSetups, self::IntegrationErrors], true);
    }

    /** Says something about the whole practice, so managing one department is not enough. */
    public function isForWholeCompany(): bool
    {
        return $this === self::Packages;
    }
}
