<?php

use App\Modules\Banners\Http\BannerController;
use App\Modules\Certificates\Http\CertificateController;
use App\Modules\Companies\Http\CompanyLogoController;
use App\Modules\Companies\Http\CompanySwitchController;
use App\Modules\Companies\Http\InvitationController;
use App\Modules\Courses\Http\CourseImageController;
use App\Modules\Courses\Http\LessonFileController;
use App\Modules\Identity\Http\DemoSignInController;
use App\Modules\Identity\Http\MarketplaceSignInController;
use App\Modules\Integrations\Moodle\Http\ExportToolController;
use App\Modules\Policies\Http\PolicyFileController;
use App\Modules\Reports\Http\ReportExportController;
use App\Modules\Scorm\Http\PackageController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

// Only on the address for packages, see SeparateContentHost. The token is the permission.
Route::controller(PackageController::class)->withoutMiddleware('web')->prefix('/package/{token}')->group(function (): void {
    Route::get('/', 'player')->name('package.player');
    Route::get('/files/{path}', 'file')->name('package.file')->where('path', '.*');
});

Route::controller(MarketplaceSignInController::class)->group(function (): void {
    Route::middleware('throttle:sign-in')->group(function (): void {
        Route::get('/auth/marketplace', 'redirect')->name('login');
        Route::get('/auth/marketplace/callback', 'callback')->name('auth.marketplace.callback');
    });

    Route::post('/logout', 'logout')->name('logout');
    Route::get('/signed-out', 'signedOut')->name('signed-out');
});

Route::get('/invitation/{token}', InvitationController::class)->name('invitation')->middleware('throttle:invitation')->where('token', '[A-Za-z0-9]+');

Route::get('/certificates/verify/{number?}', [CertificateController::class, 'verify'])->name('certificate.verify')->middleware('throttle:certificate-check');

// For people the Marketplace has confirmed, with or without an LMS account.
Route::livewire('/onboarding', 'pages::onboarding')->name('onboarding')->middleware('active');

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/companies', [CompanySwitchController::class, 'choose'])->name('companies.choose');
    Route::get('/lesson-files/{file}', LessonFileController::class)->name('lesson-file')->whereNumber('file');
    Route::get('/course-images/{course}', [CourseImageController::class, 'show'])->name('course-image')->whereNumber('course');
    Route::get('/course-images/{course}/original', [CourseImageController::class, 'original'])->name('course-image.original')->whereNumber('course');
    Route::get('/banners/{banner}', BannerController::class)->name('banner')->whereNumber('banner');
    Route::get('/practice-logos/{company}', CompanyLogoController::class)->name('practice-logo')->whereNumber('company');
    Route::get('/policy-files/{version}', [PolicyFileController::class, 'current'])->name('policy-file')->whereNumber('version');
    Route::get('/policy-files/draft/{policy}', [PolicyFileController::class, 'draft'])->name('policy-draft')->whereNumber('policy');
    // One's own records, from every practice: they stay when access to a practice has ended.
    Route::get('/report-files/{export}', ReportExportController::class)->name('report-file')->whereNumber('export');
    Route::livewire('/training-history', 'pages::history')->name('history');
    Route::livewire('/notifications', 'pages::notifications')->name('notifications');
    Route::livewire('/profile', 'pages::profile')->name('profile');
    Route::livewire('/my-certificates', 'pages::certificates')->name('certificates');
    Route::livewire('/my-badges', 'pages::badges')->name('badges');
    Route::livewire('/my-level', 'pages::levels')->name('levels');
    Route::get('/certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificate.download')->whereNumber('certificate')->middleware('throttle:60,1');
    Route::post('/companies/switch', [CompanySwitchController::class, 'switch'])->name('companies.switch');

    // Every route in here needs a test in CompanyIsolationTest.
    Route::middleware('company')->group(function (): void {
        Route::livewire('/dashboard', 'pages::dashboard')->name('dashboard');
        Route::livewire('/company/overview', 'pages::company.overview')->name('company.overview');
        Route::livewire('/company/logo', 'pages::company.logo')->name('company.logo');
        Route::livewire('/company/reports', 'pages::company.reports')->name('company.reports');
        Route::livewire('/company/people', 'pages::company.people')->name('company.people');
        Route::livewire('/company/people/{member}', 'pages::company.person')->name('company.person')->whereNumber('member');
        Route::livewire('/company/invitations', 'pages::company.invitations')->name('company.invitations');
        Route::livewire('/company/groups', 'pages::company.groups')->name('company.groups');
        Route::livewire('/company/role-requests', 'pages::company.approvals')->name('company.approvals');
        Route::livewire('/training/{enrollment}', 'pages::training')->name('training')->whereNumber('enrollment');
        Route::livewire('/training/{enrollment}/lessons/{lesson}', 'pages::training-lesson')->name('training.lesson')->whereNumber(['enrollment', 'lesson']);
        Route::livewire('/company/enrollments', 'pages::company.enrollments')->name('company.enrollments');
        Route::livewire('/company/bulk-upload', 'pages::company.bulk-upload')->name('company.bulk-upload');
        Route::livewire('/company/course-rules', 'pages::company.rules')->name('company.rules');
        Route::livewire('/policies', 'pages::policies')->name('policies');
        Route::livewire('/policies/{policy}', 'pages::policy')->name('policy')->whereNumber('policy');
        Route::livewire('/company/policies', 'pages::company.policies')->name('company.policies');
        Route::livewire('/company/policies/{policy}', 'pages::company.policy')->name('company.policy')->whereNumber('policy');
        Route::livewire('/company/sessions', 'pages::company.sessions')->name('company.sessions');
        Route::livewire('/company/sessions/{session}', 'pages::company.session')->name('company.session')->whereNumber('session');
        Route::livewire('/company/learning-paths', 'pages::company.paths')->name('company.paths');
        Route::livewire('/company/learning-paths/{path}', 'pages::company.path')->name('company.path')->whereNumber('path');
        Route::livewire('/company/courses', 'pages::company.courses')->name('company.courses');
        Route::livewire('/company/courses/{course}', 'pages::company.course')->name('company.course')->whereNumber('course');
        Route::livewire('/company/courses/{course}/preview', 'pages::company.course-preview')->name('company.course.preview')->whereNumber('course');
        Route::livewire('/my-access', 'pages::access')->name('access');
    });

    Route::middleware('platform')->prefix('platform')->name('platform.')->group(function (): void {
        Route::livewire('/overview', 'pages::platform.overview')->name('overview');
        Route::livewire('/reports', 'pages::platform.reports')->name('reports');
        Route::livewire('/companies', 'pages::platform.companies')->name('companies');
        Route::livewire('/companies/{company}', 'pages::platform.company')->name('company')->whereNumber('company');
        Route::livewire('/courses', 'pages::platform.courses')->name('courses');
        Route::livewire('/courses/{course}', 'pages::platform.course')->name('course')->whereNumber('course');
        Route::livewire('/courses/{course}/preview', 'pages::platform.course-preview')->name('course.preview')->whereNumber('course');
        Route::livewire('/policies', 'pages::platform.policies')->name('policies');
        Route::livewire('/policies/{policy}', 'pages::platform.policy')->name('policy')->whereNumber('policy');
        Route::livewire('/sessions', 'pages::platform.sessions')->name('sessions');
        Route::livewire('/sessions/{session}', 'pages::platform.session')->name('session')->whereNumber('session');
        Route::livewire('/learning-paths', 'pages::platform.paths')->name('paths');
        Route::livewire('/learning-paths/{path}', 'pages::platform.path')->name('path')->whereNumber('path');
        Route::livewire('/course-rules', 'pages::platform.rules')->name('rules');
        Route::livewire('/course-categories', 'pages::platform.categories')->name('categories');
        Route::livewire('/certificates', 'pages::platform.certificates')->name('certificates');
        Route::livewire('/certificates/{design}', 'pages::platform.certificate')->name('certificate')->whereNumber('design');
        Route::get('/certificate-backgrounds/{version}', [CertificateController::class, 'background'])->name('certificate.background')->whereNumber('version');
        Route::livewire('/banners', 'pages::platform.banners')->name('banners');
        Route::livewire('/sub-admins', 'pages::platform.sub-admins')->name('sub-admins');
        Route::livewire('/sub-admins/new', 'pages::platform.sub-admin')->name('sub-admin.new');
        Route::livewire('/sub-admins/{subAdmin}', 'pages::platform.sub-admin')->name('sub-admin')->whereNumber('subAdmin');
        Route::livewire('/roles', 'pages::platform.roles')->name('roles');
        Route::livewire('/roles/{role}', 'pages::platform.role')->name('role');
        Route::livewire('/permissions', 'pages::platform.permissions')->name('permissions');
        Route::livewire('/marketplace-events', 'pages::platform.events')->name('events');
        Route::livewire('/marketplace-comparison', 'pages::platform.reconciliation')->name('reconciliation');
        Route::livewire('/data-import', 'pages::platform.import')->name('import');
        Route::get('/data-import/export-tool', ExportToolController::class)->name('import.tool');
        Route::livewire('/system', 'pages::platform.system')->name('system');
        Route::livewire('/audit-log', 'pages::platform.audit')->name('audit');
        Route::livewire('/account-setups', 'pages::platform.setups')->name('setups');
        Route::livewire('/role-requests', 'pages::platform.approvals')->name('approvals');
    });
});

if (app()->isLocal()) {
    Route::view('/dev/ui', 'dev.ui')->name('dev.ui');
    Route::get('/dev/sign-in', [DemoSignInController::class, 'choose'])->name('dev.sign-in');
    Route::post('/dev/sign-in', [DemoSignInController::class, 'signIn']);
}
