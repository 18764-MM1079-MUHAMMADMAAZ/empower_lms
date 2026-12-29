<?php

namespace App\Modules\Reports\Jobs;

use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ExportStatus;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Reports\Notifications\ExportDone;
use App\Modules\Reports\Services\ReportAccess;
use App\Modules\Reports\Services\ReportBuilder;
use App\Modules\Reports\Services\ReportFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** What the reader may see is worked out again here: it may have changed while the job was waiting. */
class BuildExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    /** The person is waiting for it on the page and needs no notice. */
    public bool $isAtOnce = false;

    /** Up to this many rows are in the order of the page; more are read in blocks, by ID. */
    private const int IN_ORDER = 10_000;

    public function __construct(public readonly int $exportId)
    {
        $this->onQueue('exports');
    }

    public function handle(ReportBuilder $reports, ReportFile $files, ReportAccess $access): void
    {
        $export = ReportExport::query()->with(['user', 'company'])->findOrFail($this->exportId);

        if ($export->status !== ExportStatus::Waiting) {
            return;
        }

        $departments = $access->departments($export->user, $export->company_id);
        $filters = ReportFilters::of($export->filters);
        $query = $reports->query($export->kind, $export->user, $export->company_id, $filters);
        $columns = $reports->columns($export->kind, $export->company_id === null, $reports->courseColumns($export->kind, $export->user, $export->company_id, $filters));
        $total = $query->getCountForPagination();
        $source = $total <= self::IN_ORDER ? $query->limit(self::IN_ORDER)->get()->lazy()
            : $query->reorder()->lazyById(1000, $reports->idColumn($query), 'row_id')->take($export->format->maxRows());

        $rows = 0;
        $path = $files->write($export, array_values($columns), (function () use ($source, $reports, $export, $columns, &$rows) {
            foreach ($source as $row) {
                $rows++;

                yield array_values($reports->row($export->kind, $row, $columns));
            }
        })());

        $export->forceFill(['status' => ExportStatus::Ready, 'rows' => $rows, 'department_ids' => $departments, 'path' => $path])->save();

        if (! $this->isAtOnce) {
            $export->user->notify(new ExportDone($export));
        }
    }

    public function atOnce(): self
    {
        $this->isAtOnce = true;

        return $this;
    }

    public function failed(?Throwable $e): void
    {
        $export = ReportExport::query()->with('user')->where('status', ExportStatus::Waiting)->find($this->exportId);

        if ($export !== null) {
            $export->forceFill(['status' => ExportStatus::Failed])->save();

            if (! $this->isAtOnce) {
                $export->user->notify(new ExportDone($export));
            }
        }
    }
}
