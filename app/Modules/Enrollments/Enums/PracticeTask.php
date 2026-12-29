<?php

namespace App\Modules\Enrollments\Enums;

use App\Modules\Enrollments\Actions\RemindLearners;
use App\Modules\Enrollments\Actions\RenewTraining;
use App\Modules\Enrollments\Actions\TellAdminsWhoIsLate;

/** What RunPracticeTask does for each practice at its time. */
enum PracticeTask: string
{
    case Renew = 'renew';
    case Remind = 'remind';
    case TellAdmins = 'tell_admins';

    /** @return class-string with handle(Company) */
    public function action(): string
    {
        return match ($this) {
            self::Renew => RenewTraining::class,
            self::Remind => RemindLearners::class,
            self::TellAdmins => TellAdminsWhoIsLate::class,
        };
    }
}
