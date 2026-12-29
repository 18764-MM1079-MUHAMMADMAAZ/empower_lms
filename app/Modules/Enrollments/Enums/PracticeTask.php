<?php

namespace App\Modules\Enrollments\Enums;

use App\Modules\Enrollments\Actions\RemindLearners;
use App\Modules\Enrollments\Actions\RenewTraining;
use App\Modules\Enrollments\Actions\TellAdminsWhoIsLate;
use App\Modules\Policies\Actions\RemindOfPolicies;

/** What RunPracticeTask does for each practice at its time. */
enum PracticeTask: string
{
    case Renew = 'renew';
    case Remind = 'remind';
    case TellAdmins = 'tell_admins';
    case RemindOfPolicies = 'remind_of_policies';

    /** @return class-string with handle(Company) */
    public function action(): string
    {
        return match ($this) {
            self::Renew => RenewTraining::class,
            self::Remind => RemindLearners::class,
            self::TellAdmins => TellAdminsWhoIsLate::class,
            self::RemindOfPolicies => RemindOfPolicies::class,
        };
    }
}
