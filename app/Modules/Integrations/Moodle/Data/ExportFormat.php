<?php

namespace App\Modules\Integrations\Moodle\Data;

/**
 * What an export file holds. The export tool for the Moodle server is made from this list, so that both
 * always agree. Only what the import reads is in it: no passwords, for example.
 */
class ExportFormat
{
    public const string NAME = 'empower-moodle-export';

    public const int VERSION = 1;

    /** Columns that hold text end with "*"; all others hold numbers. Each table also has its ID. */
    public const array TABLES = [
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

    /** Which rows are needed; without an entry, all. "{x}" is the table x with Moodle's prefix. */
    public const array ONLY = [
        'user' => 'id in (select userid from {company_users}) or id in (select userid from {local_iomad_track})',
        'context' => 'contextlevel = 70',
        'files' => "filesize > 0 and ((component in ('mod_resource', 'mod_scorm') and filearea = 'content') or component = 'mod_customcert')",
        'grade_items' => "itemtype = 'mod' and itemmodule = 'quiz'",
        'question_attempts' => 'questionusageid in (select uniqueid from {quiz_attempts})',
        'question_attempt_steps' => 'questionattemptid in (select id from {question_attempts} where questionusageid in (select uniqueid from {quiz_attempts}))',
        'question_attempt_step_data' => 'attemptstepid in (select id from {question_attempt_steps} where questionattemptid in (select id from {question_attempts} where questionusageid in (select uniqueid from {quiz_attempts})))',
    ];

    /** Numbers that tell a person whether it is the right Moodle. */
    public const array FACTS = [
        'Practices' => 'select count(*) from {company}',
        'Practices with a Marketplace code' => "select count(*) from {company} where code like 'TEHR-_%' or code like 'CC-_%' or code like 'MP-_%'",
        'People' => 'select count(distinct userid) from {company_users}',
        'People with a Marketplace ID' => "select count(*) from {user} where deleted = 0 and idnumber <> '' and substr(username, 1, 3) = 'mp_' and substr(username, 4) = idnumber",
        'Courses' => 'select count(*) from {course} where id > 1',
        'Finished trainings' => 'select count(*) from {local_iomad_track} where timecompleted > 0',
        'Certificates' => 'select count(*) from {customcert_issues}',
    ];
}
