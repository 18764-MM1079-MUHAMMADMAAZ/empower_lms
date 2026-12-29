<?php

namespace App\Modules\Reports\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use App\Modules\Reports\Enums\ExportStatus;
use App\Modules\Reports\Models\ReportExport;

class ExportDone extends PortalNotification
{
    private readonly string $report;

    private readonly bool $isReady;

    private readonly ?int $companyId;

    public function __construct(ReportExport $export)
    {
        [$this->report, $this->isReady, $this->companyId] = [$export->kind->label(), $export->status === ExportStatus::Ready, $export->company_id];
    }

    public function notice(): Notice
    {
        return new Notice(
            $this->isReady ? 'Your report file is ready' : 'A report file could not be made',
            $this->isReady ? "{$this->report}. Download it within 3 days." : "{$this->report}. Please try again.",
            $this->companyId === null ? Portal::Platform : Portal::Practice,
            $this->companyId === null ? 'platform.reports' : 'company.reports',
            companyId: $this->companyId,
        );
    }
}
