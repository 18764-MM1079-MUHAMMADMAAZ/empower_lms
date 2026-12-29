<?php

namespace App\Modules\Reports\Enums;

enum ReportKind: string
{
    case People = 'people';
    case Departments = 'departments';
    case Overview = 'overview';
    case Courses = 'courses';
    case Enrollments = 'enrollments';
    case Finished = 'finished';
    case Unfinished = 'unfinished';
    case Overdue = 'overdue';
    case QuizResults = 'quiz_results';
    case Certificates = 'certificates';
    case Attendance = 'attendance';
    case Feedback = 'feedback';
    case Policies = 'policies';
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
            self::Overview => 'Completion overview',
            self::Courses => 'Completion by course',
            self::Enrollments => 'Course enrollments',
            self::Finished => 'Finished courses',
            self::Unfinished => 'Unfinished courses',
            self::Overdue => 'Late training',
            self::QuizResults => 'Quiz results',
            self::Certificates => 'Certificates',
            self::Attendance => 'Session attendance',
            self::Feedback => 'Course feedback',
            self::Policies => 'Policies',
            self::Roles => 'Roles',
            self::Suspensions => 'Suspensions',
            self::Packages => 'Training packages',
            self::Companies => 'Companies',
            self::FailedSetups => 'Failed account setups',
            self::IntegrationErrors => 'Marketplace connection errors',
        };
    }

    /** What the report is about in one line, where its name does not say it. */
    public function description(): ?string
    {
        return match ($this) {
            self::Overview => 'Every active person and every course at one glance.',
            self::Courses => 'How far the active people are with each course.',
            self::Overdue => 'Active people who did not finish by the due date. Those who wait longest come first.',
            self::Attendance => 'Who had a place in a classroom session or webinar, and who came.',
            self::Feedback => 'What people thought of the courses they finished, from 1 to 5, without names.',
            self::Policies => 'Which policies the active people have confirmed. Those who still have to come first.',
            default => null,
        };
    }

    /** The heading above it in the list of reports. */
    public function group(): string
    {
        return match (true) {
            $this->isForPlatform() => 'Platform',
            $this->isAboutCourses() => 'Training',
            default => 'People and practice',
        };
    }

    /** Which date the date filter is about, or null when the report has none. */
    public function dateLabel(): ?string
    {
        return match ($this) {
            self::People => 'Joined',
            self::Enrollments, self::Unfinished, self::Courses => 'Enrolled',
            self::Finished, self::Certificates => 'Finished',
            self::QuizResults => 'Handed in',
            self::Attendance => 'Held',
            self::Suspensions => 'Suspended',
            self::Packages => 'Starts',
            self::FailedSetups => 'Asked',
            self::IntegrationErrors => 'Happened',
            self::Departments, self::Overview, self::Overdue, self::Feedback, self::Policies, self::Roles, self::Companies => null,
        };
    }

    public function isAboutPeople(): bool
    {
        return in_array($this, [self::People, self::Overview, self::Courses, self::Enrollments, self::Finished, self::Unfinished, self::Overdue, self::QuizResults, self::Certificates, self::Attendance, self::Policies, self::Roles, self::Suspensions], true);
    }

    public function isAboutCourses(): bool
    {
        return in_array($this, [self::Overview, self::Courses, self::Enrollments, self::Finished, self::Unfinished, self::Overdue, self::QuizResults, self::Certificates, self::Attendance, self::Feedback], true);
    }

    /** Only for the people who run the whole LMS. */
    public function isForPlatform(): bool
    {
        return in_array($this, [self::Companies, self::FailedSetups, self::IntegrationErrors], true);
    }

    /** Says something about the whole practice, or could tell who wrote something, so managing one department is not enough. */
    public function isForWholeCompany(): bool
    {
        return in_array($this, [self::Packages, self::Feedback], true);
    }
}
