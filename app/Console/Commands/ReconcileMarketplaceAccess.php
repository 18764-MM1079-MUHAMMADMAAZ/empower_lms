<?php

namespace App\Console\Commands;

use App\Modules\Integrations\Marketplace\Actions\ReconcileAccess;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Integrations\Marketplace\Models\ReconciliationRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lms:reconcile-marketplace-access {--dry-run : Only show what would change} {--if-broken-off : Only when the last run was broken off}')]
#[Description('Compare who has access with Empower Marketplace and repair what events have missed')]
class ReconcileMarketplaceAccess extends Command
{
    public function handle(ReconcileAccess $reconcile): int
    {
        if ($this->option('if-broken-off') && ReconciliationRun::query()->where('is_dry_run', false)->latest('id')->first()?->status !== ReconciliationStatus::Aborted) {
            $this->components->info('The last run was not broken off.');

            return self::SUCCESS;
        }

        $run = $reconcile->handle((bool) $this->option('dry-run'));

        if ($run === null) {
            $this->components->error('Another comparison is still running.');

            return self::FAILURE;
        }

        $this->components->info($run->status->label().($run->problem === null ? '' : ": {$run->problem}").($run->is_dry_run ? ' (nothing was changed)' : ''));

        foreach ($run->counts as $name => $number) {
            $this->components->twoColumnDetail(str($name)->replace('_', ' ')->ucfirst()->toString(), (string) $number);
        }

        return in_array($run->status, [ReconciliationStatus::Completed, ReconciliationStatus::Unresolved], true) ? self::SUCCESS : self::FAILURE;
    }
}
