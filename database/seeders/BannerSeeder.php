<?php

namespace Database\Seeders;

use App\Modules\Banners\Actions\ManageBanner;
use App\Modules\Banners\Models\Banner;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/** The first banner. It does not come back once someone has deleted it. */
class BannerSeeder extends Seeder
{
    public function run(ManageBanner $manage): void
    {
        if (Banner::withTrashed()->exists()) {
            return;
        }

        $manage->save(null, 'Turn regulation into routine',
            'Turn regulation into routine. Empower puts HIPAA, OSHA, and state-specific PHI/PII training on one platform your staff actually finishes. Tracked, audit-ready, and always current. Coverage: HIPAA, OSHA, Workplace Ethics, Cyber Security.',
            null, true, new UploadedFile(public_path('images/compliance_banner.png'), 'compliance_banner.png', test: true), by: null);
    }
}
