<?php

namespace App\Modules\Tours\Services;

use App\Models\User;
use App\Modules\Companies\Enums\Portal;
use App\Modules\Roles\Services\PlatformAccess;

/**
 * What "Take a tour" explains, for each portal and page. A step names an element marked with
 * data-tour; the browser leaves out steps whose element is not on the page, so nobody hears about
 * something their role does not have. The texts are put on the page as HTML: never add outside text.
 */
class TourGuide
{
    /** The first page of each portal also explains the portal itself. */
    private const array WELCOME = [
        'learner' => ['Welcome to your training', 'Here you take your courses and find your certificates. This short tour shows where everything is.', 'My training has your courses. My certificates and Training history keep everything you finished. Under My access you can ask to become Practice Admin.'],
        'practice' => ['Welcome to your practice', 'Here you look after the training of your practice. This short tour shows where everything is.', 'Everything for your practice is here. You see the pages that belong to your role.'],
        'platform' => ['Welcome to the platform', 'Here you look after all practices on Empower LMS. This short tour shows where everything is.', 'Practices and reports come first, then global courses and certificates, then requests, the Marketplace and the system. A Super Admin decides which of these you see. Select a heading to close or open its part.'],
    ];

    /** @var array<string, list<array{string, string, string}>> element, title, text */
    private const array PAGES = [
        // My learning
        'dashboard' => [['courses', 'Your courses', 'What you still have to do comes first. Open a course to start or to go on where you stopped.']],
        'certificates' => [['header', 'My certificates', 'Every certificate you earned, in all of your practices. You keep them when your access ends.'], ['table', 'Download', 'Download a certificate as a PDF. Anyone who receives it can check its number.']],
        'badges' => [['earned', 'Your badges', 'You get them for what you do in your training. You keep them when your access ends.'], ['open', 'Still to earn', 'Each card says what to do for the badge.']],
        'levels' => [['mine', 'Your level', 'Your points so far, and how many you need for the next level. On the right you see what gives points.'], ['tabs', 'Leaderboard', 'The people with the most points in your practice.']],
        'history' => [['header', 'Training history', 'Every course you were enrolled in, with its dates and its result.']],
        'access' => [['current', 'What you have now', 'Your training role decides which courses you get. A Practice Admin can also manage the practice.'], ['new', 'Become Practice Admin', 'Say why you need it. You hear in the bell when it is decided.']],
        'profile' => [['about', 'About you', 'Your name and email come from your Empower Marketplace account. Change them there.'], ['table', 'Your practices', 'Every practice you belong to, with your training role.']],
        'notifications' => [['header', 'Notifications', 'Everything that appeared in the bell. Select one to open its page.']],
        'training' => [['progress', 'Your progress', 'How much of the course is done, and what is still needed to finish it.'], ['lessons', 'Lessons', 'Open the lessons here. A tick marks what is done.']],
        'training.lesson' => [['lesson', 'The lesson', 'Watch, read or take the quiz here. Your progress is saved.'], ['lessons', 'All lessons', 'Go to another lesson of this course.']],
        // Practice
        'company.overview' => [['numbers', 'At a glance', 'How many people you have, and how far their training is.'], ['courses', 'Courses', 'How many enrollments of each course are finished. Those with the most unfinished ones come first.'], ['practice', 'Practice', 'Your practice, its Practice Admins and its training package.']],
        'company.reports' => [['filters', 'Choose a report', 'Pick a report and narrow it down by person, course, status or date.'], ['report', 'The report', 'The result, with buttons to download it as Excel, CSV or PDF.']],
        'company.people' => [['search', 'Search', 'Find someone by name or email.'], ['table', 'People', 'Open a person to see their training and to change their role or access.']],
        'company.person' => [['membership', 'Membership', 'Their training role and status. Suspending someone keeps all of their records.'], ['roles', 'Role in the practice', 'Whether this person is a learner or helps to run the practice as Practice Admin.'], ['training', 'Training', 'Their courses and progress. You can pause a course or allow another quiz attempt.']],
        'company.invitations' => [['actions', 'Invite a person', 'They get an email with a personal link. You can choose their role and courses in advance.'], ['table', 'Open invitations', 'Those who have not answered yet. Send the link again or withdraw it.']],
        'company.groups' => [['group-department', 'Departments', 'Put people in departments and name managers, who then see the training of their people.'], ['group-cohort', 'Training groups', 'Any other group of people that you want to enroll together.']],
        'company.enrollments' => [['actions', 'Enroll people', 'Choose people, departments or groups, and then their courses. For many new people at once, upload an Excel or CSV file.'], ['table', 'All enrollments', 'Who takes which course, and since when.']],
        'company.bulk-upload' => [['actions', 'Sample file', 'Start with this file. It has the right columns.'], ['upload-courses', 'Courses', 'Choose the courses for everyone in the file.'], ['upload-file', 'File', 'You see what will happen to each row before anything is saved.']],
        'company.approvals' => [['requests', 'Role requests', 'People who asked for more access. Review a request to approve or decline it.']],
        'company.courses' => [['actions', 'New course', 'Create a course that only your practice uses.'], ['table', 'Your courses', 'Open a course to change its lessons and to publish it.']],
        'company.course' => [['details', 'Details', 'Title, description, category, and whether people get a certificate.'], ['image', 'Image', 'Add a picture and cut it to fit. People see it with the course.'], ['content', 'Content', 'Add a section, then its lessons: text, video, document or quiz.'], ['publish', 'Publish', 'See what is still missing, look at the preview, and publish the course when it is ready.']],
        'company.course.preview' => [['header', 'Preview', 'The course as your people see it. Nothing here is recorded.']],
        'company.logo' => [['logo', 'Practice logo', 'Choose a picture and save it. Your people see it at the top of every page.']],
        'policies' => [['policies', 'Policies', 'Open a policy, read it and confirm it at the end. The date is kept.']],
        'policy' => [['policy', 'The policy', 'Read it to the end.'], ['confirm', 'Confirm', 'Tick the box and confirm. It is recorded with your name and the date.']],
        'company.policies' => [['actions', 'New policy', 'Write a text or add a PDF. Your people read and confirm it once it is published.'], ['table', 'Policies', 'How many people have confirmed each one. Open it to see who has not.']],
        'company.policy' => [['text', 'The policy', 'What people read.'], ['publish', 'Publish', 'A new version can ask everyone to confirm again.'], ['people', 'People', 'Who has confirmed it, and when.']],
        'company.sessions' => [['actions', 'New session', 'Set a date for a lesson of the kind “Classroom or webinar”.'], ['table', 'Sessions', 'Open one to see who has a place and to note who came.']],
        'company.session' => [['facts', 'The session', 'When and where. You can change or cancel it until it begins.'], ['people', 'People', 'Add people, and after the start note who came. That finishes the lesson.']],
        'company.paths' => [['actions', 'New path', 'Put courses that belong together in a fixed order, for example for new staff.'], ['table', 'Learning paths', 'Your own paths, and those that Empower offers. Open one to see who is on it.']],
        'company.path' => [['courses', 'Courses', 'The next course opens when the one before is finished.'], ['publish', 'Publish', 'People can be enrolled once the path is published.'], ['people', 'People', 'Who is on this path, and how far they are.']],
        'company.rules' => [['actions', 'New rule', 'A rule enrolls people by itself, for example all providers, now and when they join later.'], ['rules', 'Rules', 'Your rules. They only add courses and never take one away.']],
        // Platform
        'platform.overview' => [['tasks', 'Needs attention', 'What waits for you. Select an entry to go there.'], ['numbers', 'In numbers', 'Practices, people and training on the whole platform. Each number opens its list.'], ['steps', 'Getting started', 'What is needed before people can learn. Charts take this place afterwards.'], ['activity', 'Enrolled and finished', 'Point at the lines to read a day, week or month.'], ['period', 'Choose the time', 'Look at the last 30 days, 3 months or 12 months.'], ['behind', 'Where training stands', 'Compare practices, courses or training roles. Those that need the most work come first.'], ['states', 'Where practices are', 'The darker a state, the more practices it has.'], ['ending', 'Training packages', 'Who has a package, and which ones end soon.']],
        'platform.reports' => [['filters', 'Choose a report', 'The same reports as in a practice, over all practices. Narrow them down here.'], ['report', 'The report', 'The result, with buttons to download it as Excel, CSV or PDF.']],
        'platform.companies' => [['search', 'Search', 'Find a practice by its name or practice ID, or show only those without a package.'], ['table', 'All companies', 'Every practice with its partner, people, courses and package. Open one to assign courses.']],
        'platform.company' => [['facts', 'The practice', 'Who it is, how many people it has, and whether it has a training package.'], ['show', 'Choose what to see', 'All courses, only the assigned ones, or those that are not.'], ['table', 'Courses', 'Assign a course to this practice, take it away, or set the days on which it can be used.']],
        'platform.courses' => [['actions', 'New course and quiz rules', 'Create a course that Empower offers to practices. Quiz rules sets for all quizzes when leaving hands them in.'], ['search', 'Search', 'Find a course by its title.'], ['table', 'Global courses', 'Open a course to change its lessons, publish it and choose who can use it.']],
        'platform.course' => [['details', 'Details', 'Title, description, category, and whether people get a certificate.'], ['image', 'Image', 'Add a picture and cut it to fit. People see it with the course.'], ['content', 'Content', 'Add a section, then its lessons: text, video, document or quiz.'], ['publish', 'Publish', 'See what is still missing, look at the preview, and publish the course when it is ready.'], ['offer', 'Who can use it', 'Open the course for all practices or only for some.']],
        'platform.course.preview' => [['header', 'Preview', 'The course as learners see it. Nothing here is recorded.']],
        'platform.policies' => [['actions', 'New policy', 'It is for the people of every practice.'], ['table', 'Policies', 'How many people have confirmed each one.']],
        'platform.policy' => [['text', 'The policy', 'What people read.'], ['publish', 'Publish', 'A new version can ask everyone to confirm again.']],
        'platform.sessions' => [['actions', 'New session', 'Set a date for a lesson of the kind “Classroom or webinar”. People of every practice can take part.'], ['table', 'Sessions', 'Open one to see who has a place and to note who came.']],
        'platform.session' => [['facts', 'The session', 'When and where. You can change or cancel it until it begins.'], ['people', 'People', 'Add people, and after the start note who came. That finishes the lesson.']],
        'platform.paths' => [['actions', 'New path', 'Put global courses in a fixed order. Every practice can use the path once it is published.'], ['table', 'Learning paths', 'Open a path to change its courses.']],
        'platform.path' => [['courses', 'Courses', 'The next course opens when the one before is finished.'], ['publish', 'Publish', 'Practices see the path once it is published.']],
        'platform.rules' => [['actions', 'New rule', 'A rule enrolls people by itself, for example by role or state, in all practices.'], ['rules', 'Rules', 'They only add courses and never take one away.']],
        'platform.categories' => [['actions', 'New category', 'Categories sort the courses of Empower and of all practices.'], ['table', 'Categories', 'Rename them here.']],
        'platform.certificates' => [['actions', 'New design', 'Create a design, then place its texts on your own background.'], ['table', 'Designs', 'Open a design to change it. Certificates that were issued keep their look.'], ['settings', 'Settings', 'The standard design, and whether anyone may check a certificate number without signing in.']],
        'platform.certificate' => [['header', 'Certificate designer', 'Drag each text to its place, or select it and use the arrow keys. Look at the PDF before you save.']],
        'platform.banners' => [['actions', 'New banner', 'Upload a wide picture. Every learner sees it above their courses.'], ['table', 'Banners', 'Change the order, hide a banner for a while or delete it.']],
        'platform.sub-admins' => [['actions', 'Add a sub-admin', 'Choose someone from Empower and the pages they may open.'], ['table', 'Sub-admins', 'Who may open what. Change the pages or remove someone here.']],
        'platform.sub-admin' => [['pages', 'Pages', 'Tick what this person may open. They can do everything on those pages, and see no others.']],
        'platform.sub-admin.new' => [['person', 'Person', 'Somebody from Empower who has signed in before, or somebody new with their Marketplace user ID.'], ['pages', 'Pages', 'Tick what this person may open. They can do everything on those pages, and see no others.']],
        'platform.roles' => [['table', 'Roles', 'What each role is for, and how many people have it. Open a role to see them.']],
        'platform.role' => [['permissions', 'Permissions', 'What this role allows.'], ['people', 'People', 'Everyone who has this role. For Practice Admins you can add and remove people here.']],
        'platform.permissions' => [['table', 'Permissions', 'What can be allowed in a practice, and which roles have it.']],
        'platform.setups' => [['header', 'Account setups', 'People whose account could not be set up by itself. You see the reason and can try again.']],
        'platform.events' => [['header', 'Marketplace events', 'Changes that the Marketplace reported, such as a new or cancelled package. Failed ones can be tried again.']],
        'platform.reconciliation' => [['header', 'Marketplace comparison', 'Every night the LMS checks who has access against the Marketplace, and repairs what was missed.'], ['actions', 'Start it yourself', 'Look first without changing anything, or compare and repair at once.']],
        'platform.approvals' => [['requests', 'Role requests', 'Practices decide these themselves. Those without a Practice Admin need you.']],
        'platform.audit' => [['filters', 'Search', 'Narrow the log down by practice, person, action or date.'], ['table', 'Audit log', 'Who changed what, and when. Nothing in it can be changed.']],
        'platform.import' => [['sources', 'Two ways', 'Read the live Moodle directly, or upload a file that was exported on the Moodle server.'], ['run', 'Trial run first', 'It shows what would come over and changes nothing. Only then can you import.'], ['history', 'Earlier runs', 'What each run did, and what to look at.'], ['help', 'Help', 'What comes over, how to make an export, and what to do when something fails.']],
        'platform.system' => [['connection', 'Marketplace', 'Whether the connection is set up and when it last worked.'], ['work', 'Background work', 'If something waits here for long, a queue worker or the scheduler has stopped.']],
    ];

    public function __construct(private readonly PlatformAccess $platform) {}

    /** @return list<array{target: ?string, title: string, text: string}> */
    public function steps(User $user, string $route): array
    {
        $portal = Portal::ofRoute($route);
        $page = array_map(fn (array $step): array => $this->step(...$step), self::PAGES[$route] ?? []);

        if ($route !== $this->home($user, $portal) && $page !== []) {
            return $page;
        }

        [$title, $text, $menu] = self::WELCOME[$portal->value];

        return [
            $this->step(null, $title, $text),
            // On a phone the menu is behind a button; only one of the two is on the screen.
            $this->step('menu', 'Menu', $menu),
            $this->step('sidebar', 'Menu', $menu),
            ...$page,
            $this->step('bell', 'Notifications', $this->bell($portal)),
            $this->step('account', 'Your account', 'Your profile, your practices and signing out are here.'),
            $this->step('tour', 'Take a tour', 'Most pages have a tour of their own. Start it here at any time.'),
        ];
    }

    public function has(string $route): bool
    {
        return isset(self::PAGES[$route]);
    }

    /** A portal's tour opens by itself the first time someone comes to its first page. */
    public function opensByItself(User $user, string $route): bool
    {
        $portal = Portal::ofRoute($route);

        return $route === $this->home($user, $portal) && ! $this->isSeen($user, $portal);
    }

    public function isSeen(User $user, Portal $portal): bool
    {
        return in_array($portal->value, $user->tours_seen ?? [], true);
    }

    public function markSeen(User $user, Portal $portal): void
    {
        if (! $this->isSeen($user, $portal)) {
            $user->forceFill(['tours_seen' => [...$user->tours_seen ?? [], $portal->value]])->save();
        }
    }

    /** A sub-admin may begin on another page than the overview. */
    private function home(User $user, Portal $portal): string
    {
        return ($portal === Portal::Platform ? $this->platform->home($user) : null) ?? $portal->home();
    }

    private function bell(Portal $portal): string
    {
        return match ($portal) {
            Portal::Learner => 'New courses, certificates and answers to your requests appear here.',
            Portal::Practice => 'People who ask to join, role requests and finished report files appear here.',
            Portal::Platform => 'Requests that wait for Empower, and failures of the Marketplace connection, appear here.',
        };
    }

    /** @return array{target: ?string, title: string, text: string} */
    private function step(?string $target, string $title, string $text): array
    {
        return ['target' => $target, 'title' => $title, 'text' => $text];
    }
}
