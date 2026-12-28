<?php

namespace App\Modules\Reports\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ExportFormat;
use App\Modules\Reports\Enums\ExportStatus;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Jobs\BuildExport;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Reports\Services\ReportBuilder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestExport
{
    private const int AT_ONCE = 3;

    public function __construct(private readonly ReportBuilder $reports, private readonly AuditLogger $audit) {}

    /**
     * @param  int|null  $companyId  null for all companies; from the open practice, never from the browser
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(ReportKind $kind, User $reader, ?int $companyId, ReportFilters $filters, ExportFormat $format): ReportExport
    {
        $rows = $this->reports->query($kind, $reader, $companyId, $filters)->count();

        if ($rows === 0) {
            $this->refuse('There is nothing to export.');
        }

        if ($rows > $format->maxRows()) {
            $this->refuse($format->label().' files hold at most '.number_format($format->maxRows()).' rows. Use the filters'.($rows <= ExportFormat::Csv->maxRows() ? ' or choose CSV.' : '.'));
        }

        return DB::transaction(function () use ($kind, $reader, $companyId, $filters, $format): ReportExport {
            User::query()->lockForUpdate()->findOrFail($reader->id);

            if (ReportExport::query()->where('user_id', $reader->id)->where('status', ExportStatus::Waiting)->where('created_at', '>', now()->subHour())->count() >= self::AT_ONCE) {
                $this->refuse('Your last files are still being made. Please wait for them.');
            }

            $export = (new ReportExport)->forceFill(['user_id' => $reader->id, 'company_id' => $companyId, 'kind' => $kind, 'format' => $format, 'filters' => $filters->toArray(), 'status' => ExportStatus::Waiting]);
            $export->save();
            $this->audit->record(AuditAction::ReportExported, $export, $companyId, $reader, after: ['report' => $kind->value, 'format' => $format->value, 'filters' => $filters->toArray()]);
            BuildExport::dispatch($export->id);

            return $export;
        });
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['export' => $message]);
    }
}
