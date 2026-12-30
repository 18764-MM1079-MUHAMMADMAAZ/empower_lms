<?php

namespace App\Modules\Certificates\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateDesignVersion;
use App\Modules\Certificates\Models\CertificateSetting;
use App\Modules\Certificates\Services\CertificateNumber;
use App\Modules\Certificates\Services\CertificatePdf;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly PeopleAccess $people, private readonly PlatformAccess $platform) {}

    public function download(Request $request, Certificate $certificate, CertificatePdf $pdf): Response
    {
        abort_unless($this->maySee($request->user(), $certificate), 404);

        return response($pdf->make($certificate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Certificate '.$certificate->number.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Whether a certificate is real. It works after the learner has lost access to the LMS. */
    public function verify(Request $request, ?string $number = null): View|RedirectResponse
    {
        if ($request->user() === null && ! CertificateSetting::current()->public_verification) {
            return redirect()->guest(route('login'));
        }

        // The address can hold anything, also a list instead of a number.
        $asked = $number ?? $request->query('number');
        $typed = is_string($asked) ? trim(mb_substr($asked, 0, 40)) : '';

        return view('certificates.verify', [
            'typed' => $typed,
            'certificate' => Certificate::query()->whereIn('number', CertificateNumber::candidates($typed))->first(),
        ]);
    }

    /** The picture behind a design, for the page where platform admins edit it. Its route lets only them in. */
    public function background(CertificateDesignVersion $version): StreamedResponse
    {
        $disk = Storage::disk(CertificatePdf::DISK);
        abort_unless($version->background_path !== null && $disk->exists($version->background_path), 404);

        return $disk->response($version->background_path, headers: ['Content-Type' => $version->background_mime, 'Cache-Control' => 'private, no-store']);
    }

    /** One's own, whatever happened to the membership; that of someone in one's reports of the open practice; or any for platform admins. */
    private function maySee(User $user, Certificate $certificate): bool
    {
        return $certificate->user_id === $user->id
            || ($this->context->current()?->id === $certificate->company_id && $this->people->reportable($user, $certificate->company_id)->where('user_id', $certificate->user_id)->exists())
            || $this->platform->allows($user, PlatformPermission::Reports);
    }
}
