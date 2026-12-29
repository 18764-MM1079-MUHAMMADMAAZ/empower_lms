<?php

namespace App\Modules\Integrations\Moodle\Actions;

use App\Modules\Certificates\Actions\IssueCertificate;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Integrations\Moodle\Data\ImportReport;
use App\Modules\Integrations\Moodle\Enums\MoodleRecordKind;
use App\Modules\Integrations\Moodle\Services\ImportedRecords;
use App\Modules\Integrations\Moodle\Services\MoodleQuiz;
use App\Modules\Integrations\Moodle\Services\MoodleSource;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizAttempt;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who took which course for which company, what they did in it, and their certificates. IOMAD keeps
 * a line per person, course and company in local_iomad_track. It writes no emails.
 */
class ImportTraining
{
    /** Moodle's states of an activity that is done; 3 means done but not passed. */
    private const array DONE = [1, 2];

    /** @var array<string, int> member IDs by "company/user", with the IDs of the LMS */
    private array $members = [];

    /** @var array<int, int> company IDs by member */
    private array $companies = [];

    /** @var array<string, list<int>> enrollment IDs, the newest last, by Moodle's "user/course" */
    private array $enrollments = [];

    /** @var array<int, true> enrollments that this run made */
    private array $made = [];

    public function __construct(
        private readonly MoodleSource $moodle,
        private readonly ImportedRecords $records,
        private readonly ImportCourses $courses,
        private readonly MoodleQuiz $quizzes,
        private readonly IssueCertificate $certificates,
    ) {}

    public function handle(ImportReport $report): void
    {
        [$this->enrollments, $this->made] = [[], []];
        $members = CompanyMember::query()->get(['id', 'company_id', 'user_id']);
        $this->members = $members->mapWithKeys(fn (CompanyMember $member): array => [$member->company_id.'/'.$member->user_id => $member->id])->all();
        $this->companies = $members->pluck('company_id', 'id')->all();

        $this->enroll($report);
        $this->learning($report);
        $this->certify($report);
    }

    private function enroll(ImportReport $report): void
    {
        $stillEnrolled = $this->moodle->table('user_enrolments as u')->join('enrol as e', 'e.id', '=', 'u.enrolid')->where('u.status', 0)->where('e.status', 0)
            ->get(['u.userid', 'e.courseid'])->mapWithKeys(fn (object $row): array => [$row->userid.'/'.$row->courseid => true])->all();
        $track = $this->moodle->table('local_iomad_track')->orderBy('id')
            ->get(['id', 'courseid', 'coursename', 'userid', 'companyid', 'timecompleted', 'timeenrolled', 'timestarted', 'modifiedtime', 'finalscore']);

        foreach ($track->groupBy(fn (object $row): string => "{$row->companyid}/{$row->userid}/{$row->courseid}") as $lines) {
            [$first, $last] = [$lines->first(), $lines->last()];
            $user = $this->records->find(MoodleRecordKind::User, $first->userid);
            $member = $this->members[$this->records->find(MoodleRecordKind::Company, $first->companyid).'/'.$user] ?? null;
            $course = $this->records->find(MoodleRecordKind::Course, $first->courseid);

            if ($course === null && $member !== null && $lines->contains(fn (object $line): bool => $line->timecompleted > 0)) {
                $course = $this->courses->archived($first->courseid, $first->coursename, $report);
            }

            if ($member === null || $course === null) {
                $report->count($course === null ? 'Skipped: never finished enrollments in courses that Moodle has deleted' : 'Skipped: enrollments of a person or company that Moodle no longer has', $lines->count());

                continue;
            }

            foreach ($lines->values() as $index => $line) {
                $known = $this->records->find(MoodleRecordKind::Enrollment, $line->id);
                $enrollmentId = $known === null
                    ? $this->create($line, $member, $course, $lines->get($index + 1), $line === $last && isset($stillEnrolled["{$line->userid}/{$line->courseid}"]), $report)
                    : $this->update($known, $line, $report);
                $this->enrollments["{$line->userid}/{$line->courseid}"][] = $enrollmentId;
            }
        }
    }

    private function create(object $line, int $memberId, int $courseId, ?object $next, bool $isOpen, ImportReport $report): int
    {
        $before = Enrollment::query()->where('company_member_id', $memberId)->where('course_id', $courseId)->orderByDesc('cycle')->get();
        $enrolledAt = MoodleSource::time($line->timeenrolled) ?? MoodleSource::time($line->timestarted) ?? MoodleSource::time($line->timecompleted) ?? now();
        $completedAt = MoodleSource::time($line->timecompleted);
        $open = $before->first(fn (Enrollment $enrollment): bool => $enrollment->status->isOpen());

        // The LMS had enrolled them in the meantime. One open enrollment is enough.
        if ($open !== null && ($isOpen || $completedAt !== null)) {
            $this->records->remember(MoodleRecordKind::Enrollment, $line->id, $open->id);

            return $this->update($open->id, $line, $report);
        }

        $status = match (true) {
            $completedAt !== null => EnrollmentStatus::Completed,
            $isOpen => EnrollmentStatus::Active,
            default => EnrollmentStatus::Withdrawn,
        };
        $enrollment = $this->save($memberId, $courseId, ($before->first()->cycle ?? 0) + 1, [
            'status' => $status, 'enrolled_at' => $enrolledAt, 'completed_at' => $completedAt,
            'withdrawn_at' => $status === EnrollmentStatus::Withdrawn ? MoodleSource::time($next?->timeenrolled) ?? MoodleSource::time($line->modifiedtime) ?? $enrolledAt : null,
            'imported_score' => $this->score($line),
        ]);
        $this->records->remember(MoodleRecordKind::Enrollment, $line->id, $enrollment->id);
        $report->count(match ($status) {
            EnrollmentStatus::Completed => 'Finished trainings',
            EnrollmentStatus::Active => 'Trainings still open',
            default => 'Trainings that were given up',
        });

        return $enrollment->id;
    }

    /** On a later run: someone has finished in Moodle since. What the LMS knows better stays. */
    private function update(int $enrollmentId, object $line, ImportReport $report): int
    {
        $completedAt = MoodleSource::time($line->timecompleted);

        if ($completedAt !== null && ($enrollment = Enrollment::query()->findOrFail($enrollmentId))->status->isOpen()) {
            $this->finish($enrollment, $completedAt, $this->score($line));
            $report->count('Open trainings that are finished now');
        }

        return $enrollmentId;
    }

    private function score(object $line): ?int
    {
        return $line->finalscore > 0 ? min(100, (int) floor($line->finalscore)) : null;
    }

    /** @param  array<string, mixed>  $values */
    private function save(int $memberId, int $courseId, int $cycle, array $values): Enrollment
    {
        $enrollment = (new Enrollment)->forceFill([
            'company_id' => $this->companies[$memberId], 'company_member_id' => $memberId, 'course_id' => $courseId, 'cycle' => $cycle, 'assignment_source' => AssignmentSource::Import, ...$values,
        ]);
        $enrollment->save();
        $this->made[$enrollment->id] = true;

        return $enrollment;
    }

    private function finish(Enrollment $enrollment, CarbonInterface $at, ?int $score = null): void
    {
        $enrollment->forceFill(['status' => EnrollmentStatus::Completed, 'completed_at' => $at, 'suspended_at' => null, 'withdrawn_at' => null, 'imported_score' => $score ?? $enrollment->imported_score])->save();
        $this->made[$enrollment->id] = true;
    }

    /** Lessons and quizzes. They belong to the newest enrollment of the person in the course. */
    private function learning(ImportReport $report): void
    {
        $lessons = $this->records->all(MoodleRecordKind::Lesson);
        $done = $this->moodle->table('course_modules_completion as c')->join('course_modules as m', 'm.id', '=', 'c.coursemoduleid')->whereIn('c.completionstate', self::DONE)
            ->get(['c.userid', 'c.coursemoduleid', 'c.timemodified', 'm.course'])->groupBy(fn (object $row): string => "{$row->userid}/{$row->course}");
        $attempts = $this->moodle->table('quiz_attempts as a')->join('quiz as q', 'q.id', '=', 'a.quiz')->where('a.state', 'finished')->where('a.preview', 0)->orderBy('a.attempt')
            ->get(['a.*', 'q.course', 'q.sumgrades as possible', 'q.timelimit'])->groupBy(fn (object $row): string => "{$row->userid}/{$row->course}");
        $issues = $this->issues();
        $quizLessons = $this->moodle->table('course_modules as m')->join('modules as t', 't.id', '=', 'm.module')->where('t.name', 'quiz')->pluck('m.id', 'm.instance');
        $required = Lesson::query()->where('is_required', true)->whereIn('id', $lessons)->get(['id', 'course_id', 'type'])->groupBy('course_id');

        foreach ($done->keys()->concat($attempts->keys())->concat($issues->keys())->unique() as $key) {
            [$userId, $courseId] = array_map(intval(...), explode('/', $key));
            $times = [
                ...$done->get($key, collect())->pluck('timemodified')->all(),
                ...$attempts->get($key, collect())->pluck('timestart')->all(),
                ...($issues->has($key) ? [$issues[$key]->timecreated] : []),
            ];
            $enrollment = $this->enrollmentFor($userId, $courseId, min(array_filter($times) ?: [now()->getTimestamp()]), $report);

            if ($enrollment === null) {
                continue;
            }

            $finished = [];
            // Moodle keeps one record for all the times that someone takes a course.
            $isRepeat = $enrollment->cycle > 1 && Enrollment::query()->where('company_member_id', $enrollment->company_member_id)->where('course_id', $enrollment->course_id)->where('cycle', '<', $enrollment->cycle)->whereHas('lessonProgress')->exists();

            foreach ($attempts->get($key, collect()) as $attempt) {
                $lessonId = $lessons[$quizLessons[$attempt->quiz] ?? 0] ?? null;

                if ($lessonId !== null && $this->attempt($attempt, $enrollment, $lessonId, $report)) {
                    $finished[$lessonId] ??= (int) $attempt->timefinish;
                }
            }

            foreach ($done->get($key, collect()) as $row) {
                if (isset($lessons[$row->coursemoduleid])) {
                    $finished[$lessons[$row->coursemoduleid]] ??= (int) $row->timemodified;
                }
            }

            $issue = $issues->get($key);

            if ($isRepeat) {
                $since = $enrollment->enrolled_at->getTimestamp();
                $finished = array_filter($finished, fn (int $time): bool => $time >= $since);
                $issue = $issue?->timecreated >= $since ? $issue : null;
            }

            foreach ($finished as $lessonId => $time) {
                $at = MoodleSource::time($time) ?? $enrollment->enrolled_at;
                DB::table('lesson_progress')->insertOrIgnore(['enrollment_id' => $enrollment->id, 'lesson_id' => $lessonId, 'course_id' => $enrollment->course_id, 'opened_at' => $at, 'completed_at' => $at, 'created_at' => now(), 'updated_at' => now()]);
            }

            $this->finishWhenDone($enrollment, $finished, $required->get($enrollment->course_id, collect()), $issue, $report);
        }
    }

    /**
     * Moodle marked a course as finished only when a nightly job got to it. Here the lessons decide,
     * and a certificate from Moodle proves it too.
     *
     * @param  array<int, int>  $finished  times by lesson
     * @param  Collection<int, Lesson>  $required
     */
    private function finishWhenDone(Enrollment $enrollment, array $finished, Collection $required, ?object $issue, ImportReport $report): void
    {
        if ($enrollment->status === EnrollmentStatus::Completed || ! ($enrollment->status->isOpen() || isset($this->made[$enrollment->id]))) {
            return;
        }

        $isDone = $required->isNotEmpty() && $required->every(fn (Lesson $lesson): bool => isset($finished[$lesson->id]));

        if (! $isDone && $issue === null) {
            return;
        }

        $quiz = $required->firstWhere('type', LessonType::Quiz);
        $time = max([0, ...array_intersect_key($finished, $required->keyBy('id')->all())]);
        // Without the other lessons, the quiz is what the certificate was for.
        $time = $isDone ? $time : ($finished[$quiz?->id ?? 0] ?? $issue->timecreated);
        $this->finish($enrollment, MoodleSource::time($time) ?? $enrollment->enrolled_at);
        $report->count('Trainings finished by their lessons or a certificate');
    }

    private function enrollmentFor(int $userId, int $courseId, int $since, ImportReport $report): ?Enrollment
    {
        $ids = $this->enrollments["{$userId}/{$courseId}"] ?? [];

        if ($ids !== []) {
            $all = Enrollment::query()->whereKey($ids)->withMax('lessonProgress as learned_at', 'completed_at')->orderBy('id')->get();
            // An earlier run gave their learning to this one. Only a new enrollment since then starts afresh.
            $chosen = $all->whereNotNull('learned_at')->last();
            $open = $all->last(fn (Enrollment $enrollment): bool => $enrollment->status->isOpen() && ($chosen === null || $enrollment->enrolled_at->gt($chosen->learned_at)));

            return $open ?? $chosen ?? $all->last(fn (Enrollment $enrollment): bool => $enrollment->status === EnrollmentStatus::Completed) ?? $all->last();
        }

        // Only in Moodle's own records, not in those of IOMAD: it goes to the person's first company.
        $course = $this->records->find(MoodleRecordKind::Course, $courseId);
        $companyId = $this->moodle->table('company_users')->where('userid', $userId)->orderBy('id')->value('companyid');
        $member = $companyId === null ? null : $this->members[$this->records->find(MoodleRecordKind::Company, $companyId).'/'.$this->records->find(MoodleRecordKind::User, $userId)] ?? null;

        if ($member === null || $course === null) {
            $report->count('Skipped: learning of people without a company');

            return null;
        }

        $enrollment = Enrollment::query()->where('company_member_id', $member)->where('course_id', $course)->orderByDesc('cycle')->first();

        if ($enrollment === null) {
            $enrollment = $this->save($member, $course, 1, ['status' => EnrollmentStatus::Active, 'enrolled_at' => MoodleSource::time($since) ?? now()]);
            $report->count('Trainings still open');
        }

        return $enrollment;
    }

    /** @return bool whether it was passed */
    private function attempt(object $attempt, Enrollment $enrollment, int $lessonId, ImportReport $report): bool
    {
        $quiz = Quiz::query()->where('lesson_id', $lessonId)->first();

        if ($quiz === null) {
            return false;
        }

        $known = $this->records->find(MoodleRecordKind::QuizAttempt, $attempt->id);

        if ($known !== null) {
            return (bool) QuizAttempt::query()->findOrFail($known)->passed;
        }

        $started = MoodleSource::time($attempt->timestart) ?? $enrollment->enrolled_at;
        $record = (new QuizAttempt)->forceFill([
            'enrollment_id' => $enrollment->id, 'quiz_id' => $quiz->id, 'pass_percent' => $quiz->pass_percent,
            'number' => (int) QuizAttempt::query()->where('enrollment_id', $enrollment->id)->where('quiz_id', $quiz->id)->max('number') + 1,
            ...$this->quizzes->attempt($attempt),
            'started_at' => $started, 'expires_at' => $attempt->timelimit > 0 ? $started->addSeconds((int) $attempt->timelimit) : null, 'submitted_at' => MoodleSource::time($attempt->timefinish) ?? $started,
            // The result is Moodle's, whatever a new calculation would say.
            'score_percent' => $attempt->possible > 0 ? min(100, (int) floor(100 * $attempt->sumgrades / $attempt->possible)) : 0,
            'passed' => $attempt->possible > 0 && 100 * $attempt->sumgrades >= $quiz->pass_percent * $attempt->possible,
        ]);
        $record->correct = count(array_filter($record->marks()));
        $record->save();
        $this->records->remember(MoodleRecordKind::QuizAttempt, $attempt->id, $record->id);
        $report->count('Quiz attempts');

        return $record->passed;
    }

    /** @return Collection<string, object{code: string, timecreated: int}> by "user/course" */
    private function issues(): Collection
    {
        return $this->moodle->table('customcert_issues as i')->join('customcert as c', 'c.id', '=', 'i.customcertid')->orderBy('i.id')
            ->get(['i.userid', 'i.code', 'i.timecreated', 'c.course'])->keyBy(fn (object $row): string => "{$row->userid}/{$row->course}");
    }

    /** One for each training that was finished. Certificates that people have already keep their number and date. */
    private function certify(ImportReport $report): void
    {
        $issues = $this->issues();
        [$people, $courses] = [array_flip($this->records->all(MoodleRecordKind::User)), array_flip($this->records->all(MoodleRecordKind::Course))];
        $used = Certificate::query()->whereIn('number', $issues->pluck('code'))->pluck('id', 'number')->all();

        foreach (array_chunk(array_keys($this->made), 500) as $ids) {
            // The newest first: a person who took the course twice got the certificate for the last time.
            $enrollments = Enrollment::query()->whereKey($ids)->where('status', EnrollmentStatus::Completed)->whereDoesntHave('certificate')
                ->with(['course', 'company', 'member.user'])->orderByDesc('id')->get();

            foreach ($enrollments as $enrollment) {
                $key = ($people[$enrollment->member->user_id] ?? 0).'/'.($courses[$enrollment->course_id] ?? 0);
                $issue = $issues->get($key);
                $issue = $issue === null || isset($used[$issue->code]) ? null : $issue;
                $certificate = $this->certificates->for($enrollment, $issue?->code, $issue === null ? null : MoodleSource::time($issue->timecreated));

                if ($certificate !== null) {
                    $report->count($issue === null ? 'New certificates for training finished in Moodle' : 'Certificates with their number from Moodle');
                }

                if ($issue !== null) {
                    $used[$issue->code] = $certificate?->id ?? 0;
                }
            }
        }
    }
}
