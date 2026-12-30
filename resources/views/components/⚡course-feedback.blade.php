<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Feedback\Models\CourseFeedback;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** What people thought of a course of the open practice, or of a global one when no company is given. */
new class extends Component
{
    #[Locked]
    public ?int $companyId = null;

    #[Locked]
    public int $courseId;

    public function render(CourseAccess $access): View
    {
        abort_if($this->companyId !== null && app(CompanyContext::class)->current()?->id !== $this->companyId, 419);
        abort_unless($access->canManage(auth()->user(), $this->companyId, PlatformPermission::Courses), 404);
        $course = Course::query()->where('owner_company_id', $this->companyId)->findOrFail($this->courseId);
        $feedback = CourseFeedback::query()->where('course_id', $course->id);

        return $this->view([
            'asks' => $course->asks_feedback,
            'seesReports' => $this->companyId !== null || app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Reports),
            'totals' => $feedback->clone()->toBase()->selectRaw('count(*) as answers, avg(usefulness) as usefulness, avg(clarity) as clarity')->first(),
            'comments' => $feedback->clone()->whereNotNull('comment')->orderByDesc('given_on')->orderByDesc('id')->limit(5)->pluck('comment', 'id'),
        ]);
    }
};
?>

<div @class(['xl:col-start-1', 'hidden' => ! $asks && $totals->answers === 0])>
    <x-ui.card title="Feedback">
        @if ($totals->answers === 0)
            <p class="text-sm text-empower-subtle">Nobody has answered yet. People are asked once they have finished the course.</p>
        @else
            <dl class="flex flex-col gap-4 sm:flex-row sm:flex-wrap">
                <x-ui.stat label="Useful for their work" :value="number_format((float) $totals->usefulness, 1).' of 5'" />
                <x-ui.stat label="Easy to understand" :value="number_format((float) $totals->clarity, 1).' of 5'" />
                <x-ui.stat :label="Str::plural('Answer', $totals->answers)" :value="(int) $totals->answers" />
            </dl>
            @if ($comments->isNotEmpty())
                <div class="border-t border-empower-border pt-4">
                    <h3 class="text-sm font-semibold text-navy">Latest comments</h3>
                    <ul class="mt-2 flex flex-col divide-y divide-empower-border text-sm">
                        @foreach ($comments as $id => $comment)
                            <li wire:key="comment-{{ $id }}" class="py-2 break-words whitespace-pre-line">{{ $comment }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($seesReports)<div><x-ui.button variant="secondary" :href="route($companyId === null ? 'platform.reports' : 'company.reports', ['report' => 'feedback', 'courseId' => $courseId])" wire:navigate>All answers</x-ui.button></div>@endif
        @endif
    </x-ui.card>
</div>
