<?php

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** A small Moodle with IOMAD: its tables in memory and a data folder of its own. */
class FakeMoodle
{
    /** Columns that hold text; all others hold numbers. */
    private const array TABLES = [
        'company' => ['name*', 'code*', 'suspended'],
        'company_users' => ['companyid', 'userid', 'departmentid', 'suspended', 'managertype'],
        'department' => ['name*', 'company', 'parent'],
        'user' => ['username*', 'idnumber*', 'firstname*', 'lastname*', 'email*', 'deleted', 'suspended', 'timecreated'],
        'course_categories' => ['name*'],
        'course' => ['fullname*', 'summary*', 'visible', 'category'],
        'course_sections' => ['course', 'section', 'name*', 'sequence*', 'visible'],
        'modules' => ['name*'],
        'course_modules' => ['course', 'module', 'instance', 'section', 'visible', 'deletioninprogress'],
        'context' => ['contextlevel', 'instanceid'],
        'files' => ['contenthash*', 'contextid', 'component*', 'filearea*', 'filepath*', 'filename*', 'filesize', 'mimetype*', 'sortorder'],
        'resource' => ['name*'],
        'scorm' => ['name*'],
        'label' => ['name*'],
        'quiz' => ['course', 'name*', 'timelimit', 'attempts', 'grade', 'sumgrades', 'shuffleanswers'],
        'grade_items' => ['itemtype*', 'itemmodule*', 'iteminstance', 'gradepass'],
        'quiz_slots' => ['quizid', 'slot'],
        'question_references' => ['component*', 'questionarea*', 'itemid', 'questionbankentryid', 'version'],
        'question_versions' => ['questionbankentryid', 'version', 'questionid', 'status*'],
        'question' => ['qtype*', 'questiontext*'],
        'question_answers' => ['question', 'answer*', 'fraction'],
        'qtype_multichoice_options' => ['questionid', 'single'],
        'quiz_attempts' => ['quiz', 'userid', 'attempt', 'uniqueid', 'preview', 'state*', 'timestart', 'timefinish', 'sumgrades'],
        'question_attempts' => ['questionusageid', 'slot', 'questionid'],
        'question_attempt_steps' => ['questionattemptid', 'sequencenumber'],
        'question_attempt_step_data' => ['attemptstepid', 'name*', 'value*'],
        'customcert' => ['course', 'templateid', 'name*'],
        'customcert_templates' => ['name*'],
        'customcert_pages' => ['templateid', 'width', 'height', 'sequence'],
        'customcert_elements' => ['pageid', 'element*', 'data*', 'posx', 'posy', 'font*', 'fontsize', 'colour*', 'width', 'refpoint', 'alignment*', 'sequence'],
        'customcert_issues' => ['userid', 'customcertid', 'code*', 'timecreated'],
        'enrol' => ['courseid', 'status'],
        'user_enrolments' => ['enrolid', 'userid', 'status'],
        'local_iomad_track' => ['courseid', 'coursename*', 'userid', 'companyid', 'timecompleted', 'timeenrolled', 'timestarted', 'modifiedtime', 'finalscore'],
        'course_modules_completion' => ['coursemoduleid', 'userid', 'completionstate', 'timemodified'],
    ];

    public readonly string $folder;

    public function __construct()
    {
        $this->folder = sys_get_temp_dir().'/fake-moodle-'.bin2hex(random_bytes(6));
        // In a file, because the import opens the connection anew.
        File::ensureDirectoryExists($this->folder);
        touch($this->folder.'/moodle.sqlite');
        config(['moodle.data_path' => $this->folder, 'database.connections.moodle' => ['driver' => 'sqlite', 'database' => $this->folder.'/moodle.sqlite', 'prefix' => 'mdl_']]);
        DB::purge('moodle');

        foreach (self::TABLES as $name => $columns) {
            $this->connection()->getSchemaBuilder()->create($name, function (Blueprint $table) use ($columns): void {
                $table->id();

                foreach ($columns as $column) {
                    str_ends_with($column, '*') ? $table->text(rtrim($column, '*'))->nullable() : $table->addColumn(in_array($column, ['finalscore', 'sumgrades', 'fraction'], true) ? 'float' : 'integer', $column)->nullable()->default(0);
                }
            });
        }

        $this->add('course', ['fullname' => 'Front page', 'visible' => 1]);

        foreach (['resource', 'scorm', 'quiz', 'customcert', 'label'] as $module) {
            $this->add('modules', ['name' => $module]);
        }
    }

    /** @param  array<string, mixed>  $values */
    public function add(string $table, array $values): int
    {
        return $this->connection()->table($table)->insertGetId($values);
    }

    /** @param  array<string, mixed>  $values */
    public function change(string $table, int $id, array $values): void
    {
        $this->connection()->table($table)->where('id', $id)->update($values);
    }

    /** @param  array<string, mixed>  $more */
    public function user(string $name, array $more = []): int
    {
        return $this->add('user', ['username' => strtolower($name), 'firstname' => $name, 'lastname' => 'Moodle', 'email' => strtolower($name).'@Example.test', 'timecreated' => 1_760_000_000, ...$more]);
    }

    /** @param  array<string, mixed>  $values */
    public function activity(int $course, string $type, array $values, int $section = 0): int
    {
        $sectionId = $this->connection()->table('course_sections')->where('course', $course)->where('section', $section)->value('id')
            ?? $this->add('course_sections', ['course' => $course, 'section' => $section, 'name' => $section === 0 ? null : 'Quiz', 'visible' => 1, 'sequence' => '']);
        $instance = $this->add($type, [...$values, ...(in_array($type, ['quiz', 'customcert'], true) ? ['course' => $course] : [])]);

        return $this->add('course_modules', [
            'course' => $course, 'module' => $this->connection()->table('modules')->where('name', $type)->value('id'), 'instance' => $instance, 'section' => $sectionId, 'visible' => 1,
        ]);
    }

    public function file(int $moduleId, string $component, UploadedFile $file, string $area = 'content'): int
    {
        $content = $file->getContent();
        $hash = sha1($content);
        $path = "{$this->folder}/filedir/{$hash[0]}{$hash[1]}/{$hash[2]}{$hash[3]}";
        File::ensureDirectoryExists($path);
        File::put($path.'/'.$hash, $content);
        $context = $this->add('context', ['contextlevel' => 70, 'instanceid' => $moduleId]);
        $this->add('files', ['contenthash' => $hash, 'contextid' => $context, 'component' => $component, 'filearea' => $area, 'filepath' => '/', 'filename' => $file->getClientOriginalName(), 'filesize' => strlen($content), 'mimetype' => '']);

        return $context;
    }

    /**
     * @param  array<string, bool>  $answers  text and whether it is right
     * @return array{int, list<int>} the question and its answers
     */
    public function question(int $quizId, int $slot, string $text, array $answers, string $type = 'multichoice', bool $isSingle = true): array
    {
        $question = $this->add('question', ['qtype' => $type, 'questiontext' => $text]);
        $slotId = $this->add('quiz_slots', ['quizid' => $quizId, 'slot' => $slot]);
        $this->add('question_references', ['component' => 'mod_quiz', 'questionarea' => 'slot', 'itemid' => $slotId, 'questionbankentryid' => $question, 'version' => null]);
        $this->add('question_versions', ['questionbankentryid' => $question, 'version' => 1, 'questionid' => $question, 'status' => 'ready']);
        $this->add('qtype_multichoice_options', ['questionid' => $question, 'single' => (int) $isSingle]);
        $ids = [];

        foreach ($answers as $answer => $isRight) {
            $ids[] = $this->add('question_answers', ['question' => $question, 'answer' => $answer, 'fraction' => $isRight ? 1 : 0]);
        }

        return [$question, $ids];
    }

    /** @param  list<array{int, list<int>, int}>  $given  question, its answers as shown, and the place of the chosen one */
    public function attempt(int $quizId, int $userId, int $number, float $points, int $time, array $given): int
    {
        $attempt = $this->add('quiz_attempts', ['quiz' => $quizId, 'userid' => $userId, 'attempt' => $number, 'uniqueid' => 1000 * $quizId + 100 * $userId + $number, 'state' => 'finished', 'timestart' => $time - 300, 'timefinish' => $time, 'sumgrades' => $points]);

        foreach ($given as $slot => [$question, $order, $chosen]) {
            $shown = $this->add('question_attempts', ['questionusageid' => 1000 * $quizId + 100 * $userId + $number, 'slot' => $slot + 1, 'questionid' => $question]);
            $first = $this->add('question_attempt_steps', ['questionattemptid' => $shown, 'sequencenumber' => 0]);
            $this->add('question_attempt_step_data', ['attemptstepid' => $first, 'name' => '_order', 'value' => implode(',', $order)]);

            // A first choice that was changed later.
            foreach ([0, $chosen] as $step => $value) {
                $id = $this->add('question_attempt_steps', ['questionattemptid' => $shown, 'sequencenumber' => $step + 1]);
                $this->add('question_attempt_step_data', ['attemptstepid' => $id, 'name' => 'answer', 'value' => (string) $value]);
            }
        }

        return $attempt;
    }

    public function remove(): void
    {
        DB::purge('moodle');
        File::deleteDirectory($this->folder);
    }

    private function connection(): Connection
    {
        return DB::connection('moodle');
    }
}
