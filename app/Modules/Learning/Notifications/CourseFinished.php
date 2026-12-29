<?php

namespace App\Modules\Learning\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;

class CourseFinished extends PortalNotification
{
    public function __construct(private readonly int $companyId, private readonly string $course, private readonly bool $hasCertificate)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        // Certificates are shown for all practices together and stay when access to one has ended.
        return $this->hasCertificate
            ? new Notice('Your certificate is ready', "You finished {$this->course}.", Portal::Learner, 'certificates')
            : new Notice('Course finished', "You finished {$this->course}.", Portal::Learner, 'dashboard', companyId: $this->companyId);
    }
}
