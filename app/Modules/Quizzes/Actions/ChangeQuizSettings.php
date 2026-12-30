<?php

namespace App\Modules\Quizzes\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Models\QuizSetting;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Sets one rule for every quiz at once, those of practices too. Open attempts keep the rules they began with. */
class ChangeQuizSettings
{
    public function __construct(private readonly PlatformAccess $platform, private readonly AuditLogger $audit) {}

    /**
     * @param  string  $maxLeaves  empty to only warn
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(string $maxLeaves, User $by): void
    {
        if (! $this->platform->allows($by, PlatformPermission::Courses)) {
            throw new AuthorizationException;
        }

        $checked = Validator::make(['maxLeaves' => trim($maxLeaves)], ['maxLeaves' => ['nullable', 'integer', 'between:1,100']], [], ['maxLeaves' => 'number of times'])->validate()['maxLeaves'];
        $number = ($checked ?? '') === '' ? null : (int) $checked;

        DB::transaction(function () use ($number, $by): void {
            $settings = QuizSetting::current();
            $before = $settings->only('max_leaves');
            $settings->forceFill(['max_leaves' => $number])->save();

            // Without watching there is nothing to count.
            $changed = Quiz::query()->where(fn (Builder $either) => $either->where('watch_leaving', true)->orWhere('full_screen', true))
                ->whereRaw('not (max_leaves <=> ?)', [$number])->update(['max_leaves' => $number]);

            if ($settings->wasRecentlyCreated || $changed > 0 || $before['max_leaves'] !== $number) {
                $this->audit->record(AuditAction::QuizSettingsChanged, $settings, actor: $by, before: $before, after: ['max_leaves' => $number, 'quizzes_changed' => $changed]);
            }
        });
    }
}
