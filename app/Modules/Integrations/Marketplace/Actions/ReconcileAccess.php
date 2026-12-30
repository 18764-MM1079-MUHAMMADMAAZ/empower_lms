<?php

namespace App\Modules\Integrations\Marketplace\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Entitlements\Actions\SyncEntitlement;
use App\Modules\Identity\Models\ExternalIdentity;
use App\Modules\Integrations\Marketplace\Data\UserRecord;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationChange;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Integrations\Marketplace\Exceptions\MarketplaceRequestFailed;
use App\Modules\Integrations\Marketplace\Models\ReconciliationRun;
use App\Modules\Integrations\Marketplace\Notifications\ReconciliationNeedsAttention;
use App\Modules\Integrations\Marketplace\Services\MarketplaceClient;
use App\Modules\Integrations\Marketplace\Services\ReconciliationPlanner;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Compares the LMS with the Marketplace and repairs what events have missed. Nothing changes unless
 * the whole answer has arrived and the change is of a normal size. It can run again at any time.
 */
class ReconcileAccess
{
    private const string LOCK = 'marketplace-reconciliation';

    /** Longer than a run takes. One that was killed blocks the next only this long. */
    private const int LOCK_SECONDS = 1800;

    public function __construct(
        private readonly MarketplaceClient $marketplace,
        private readonly ReconciliationPlanner $planner,
        private readonly SyncEntitlement $entitlements,
        private readonly ApplyPracticeState $practices,
        private readonly ApplyUserState $users,
        private readonly PlatformAccess $platform,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  User|null  $by  null for the nightly run; the caller has checked that this is a platform admin
     * @param  ReconciliationRun|null  $approved  a stopped run whose loss of access that admin accepts; a larger one stops again
     * @return ReconciliationRun|null null when another run is not finished
     */
    public function handle(bool $isDryRun = false, ?User $by = null, ?ReconciliationRun $approved = null): ?ReconciliationRun
    {
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);

        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->run($isDryRun, $by, $approved->counts ?? []);
        } finally {
            $lock->release();
        }
    }

    /** @param  array<string, int>  $approved */
    private function run(bool $isDryRun, ?User $by, array $approved): ReconciliationRun
    {
        ReconciliationRun::query()->where('status', ReconciliationStatus::Running)->update(['status' => ReconciliationStatus::Aborted, 'problem' => 'interrupted', 'finished_at' => now()]);
        $run = (new ReconciliationRun)->forceFill(['status' => ReconciliationStatus::Running, 'is_dry_run' => $isDryRun, 'started_by' => $by?->id, 'started_at' => now()->startOfSecond()]);
        $run->save();

        if ($by !== null) {
            $this->audit->record(AuditAction::ReconciliationStarted, $run, actor: $by, after: ['only_checks' => $isDryRun, 'accepted_practices' => $approved['practices_losing_access'] ?? 0, 'accepted_people' => $approved['people_losing_access'] ?? 0]);
        }

        try {
            $status = $this->entitlements($run, $approved['practices_losing_access'] ?? 0)
                ?? $this->users($run, $approved['people_losing_access'] ?? 0)
                ?? ($run->items()->where('is_unresolved', true)->exists() ? ReconciliationStatus::Unresolved : ReconciliationStatus::Completed);
        } catch (MarketplaceRequestFailed $e) {
            $status = ReconciliationStatus::Aborted;
            $run->problem = ApplyWebhookEvent::describe($e);
        } catch (Throwable $e) {
            report($e);
            $status = ReconciliationStatus::Aborted;
            $run->problem = ApplyWebhookEvent::describe($e);
        }

        $run->forceFill(['status' => $status, 'finished_at' => now()])->save();

        if (! $isDryRun && $status !== ReconciliationStatus::Completed) {
            Notification::send($this->platform->peopleWith(PlatformPermission::Reconciliation), new ReconciliationNeedsAttention($status));
        }

        return $run;
    }

    /**
     * @return ReconciliationStatus|null null to go on
     *
     * @throws MarketplaceRequestFailed
     */
    private function entitlements(ReconciliationRun $run, int $approved): ?ReconciliationStatus
    {
        $list = $this->marketplace->entitlements();
        $plan = $this->planner->entitlements($list, $run->started_at);
        $run->snapshot_id = $list->snapshotId;
        $this->count($run, ['listed' => count($list->entries), 'not_in_lms' => $plan['unknown'], 'practices_with_access' => $plan['before'], 'practices_losing_access' => $plan['losing']]);
        $isStopped = $this->planner->isTooMuch($plan['losing'], $plan['before'], $approved, $list->entries === []);

        foreach (collect($plan['changes'])->groupBy('companyId') as $companyId => $changes) {
            if (! $run->is_dry_run && ! $isStopped) {
                $changes = $this->applyTo($companyId, $changes, $run);
            }

            $this->note($run, $changes->map(fn (array $change): array => ['kind' => 'entitlement', 'subject' => $change['subject'], 'company_id' => $companyId, 'change' => $change['change']]));
        }

        if ($isStopped) {
            $run->problem = "{$plan['losing']} of {$plan['before']} practices would lose access";

            return ReconciliationStatus::Stopped;
        }

        return null;
    }

    /**
     * One practice at a time, all or nothing. A practice that cannot be saved does not stop the others.
     *
     * @param  Collection<int, array<string, mixed>>  $changes
     * @return Collection<int, array<string, mixed>> what became of them
     */
    private function applyTo(int $companyId, Collection $changes, ReconciliationRun $run): Collection
    {
        try {
            DB::transaction(function () use ($companyId, $changes, $run): void {
                Company::query()->lockForUpdate()->findOrFail($companyId);

                foreach ($changes->reject(fn (array $change): bool => $change['change']->isUnresolved()) as $change) {
                    $change['change'] === ReconciliationChange::Missing
                        ? $this->entitlements->markMissing($change['entitlement'], $run->started_at)
                        : $this->practices->handle($change['record']);
                }
            }, attempts: 3);

            return $changes;
        } catch (Throwable $e) {
            report($e);

            return $changes->map(fn (array $change): array => ['change' => ReconciliationChange::Failed] + $change);
        }
    }

    /**
     * @return ReconciliationStatus|null null to go on
     *
     * @throws MarketplaceRequestFailed
     */
    private function users(ReconciliationRun $run, int $approved): ?ReconciliationStatus
    {
        $known = ExternalIdentity::query()->where('provider', ExternalIdentity::MARKETPLACE)->select(['id', 'external_user_id', 'external_version', 'lms_access'])->get()->keyBy('external_user_id');
        $records = [];

        // Everyone first: half an answer must not suspend half of the people.
        foreach ($known->pluck('external_user_id')->chunk(MarketplaceClient::USERS_AT_ONCE) as $ids) {
            $records += $this->marketplace->userStatus($ids->values()->all());
        }

        $changed = array_filter($records, fn (UserRecord $record): bool => $known[$record->id]->external_version === null || $record->version > $known[$record->id]->external_version);
        $suspended = DB::table('external_identities')->join('company_members', 'company_members.user_id', '=', 'external_identities.user_id')
            ->join('membership_suspensions', 'membership_suspensions.company_member_id', '=', 'company_members.id')
            ->whereNull('membership_suspensions.ended_at')->whereIn('membership_suspensions.reason', ['marketplace_inactive', 'marketplace_lms_blocked'])
            ->distinct()->pluck('external_identities.external_user_id')->flip();
        $losing = count(array_filter($changed, fn (UserRecord $record): bool => ! ($record->isActive && $record->hasLmsAccess) && ! $suspended->has($record->id)));
        $before = $known->count() - $suspended->count();
        $this->count($run, ['people' => $known->count(), 'people_losing_access' => $losing]);
        $isStopped = $this->planner->isTooMuch($losing, $before, $approved);

        foreach (array_chunk($changed, 500) as $chunk) {
            $items = [];

            foreach ($chunk as $record) {
                $isApplied = $run->is_dry_run || $isStopped || $this->applyUser($record);
                // Whose version was never stored has a change only if the access is another one.
                $isNews = $known[$record->id]->external_version !== null || ($record->isActive && $record->hasLmsAccess) === $suspended->has($record->id);

                if ($isNews || ! $isApplied) {
                    $items[] = ['kind' => 'user', 'subject' => $record->id, 'company_id' => null, 'change' => $isApplied ? ReconciliationChange::UserChanged : ReconciliationChange::Failed];
                }
            }

            $this->note($run, collect($items));
        }

        if ($isStopped) {
            $run->problem = "{$losing} of {$before} people would lose access";

            return ReconciliationStatus::Stopped;
        }

        return null;
    }

    private function applyUser(UserRecord $record): bool
    {
        return rescue(fn (): bool => $this->users->handle($record), false);
    }

    /** @param  Collection<int, array{kind: string, subject: string, company_id: ?int, change: ReconciliationChange}>  $items */
    private function note(ReconciliationRun $run, Collection $items): void
    {
        DB::table('reconciliation_items')->insert($items->map(fn (array $item): array => [
            ...$item, 'change' => $item['change']->value, 'is_unresolved' => $item['change']->isUnresolved(), 'reconciliation_run_id' => $run->id, 'created_at' => now(), 'updated_at' => now(),
        ])->values()->all());

        $counts = $run->counts;

        foreach ($items as $item) {
            $counts[$item['change']->value] = ($counts[$item['change']->value] ?? 0) + 1;
        }

        $run->forceFill(['counts' => $counts])->save();
    }

    /** @param  array<string, int>  $counts */
    private function count(ReconciliationRun $run, array $counts): void
    {
        $run->forceFill(['counts' => [...$run->counts, ...$counts]])->save();
    }
}
