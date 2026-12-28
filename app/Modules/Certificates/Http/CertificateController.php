<?php

namespace App\Modules\Certificates\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Services\CertificateNumber;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Departments\Services\PeopleAccess;
use App\Support\PdfDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CertificateController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly PeopleAccess $people) {}

    public function download(Request $request, Certificate $certificate): Response
    {
        abort_unless($this->maySee($request->user(), $certificate), 404);

        return response(PdfDocument::make('certificates.'.$certificate->design, ['certificate' => $certificate], 'landscape'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Certificate '.$certificate->number.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Whether a certificate is real. It works after the learner has lost access to the LMS. */
    public function verify(Request $request, ?string $number = null): View|RedirectResponse
    {
        if (! config('certificates.public_verification') && $request->user() === null) {
            return redirect()->guest(route('login'));
        }

        $typed = trim($number ?? $request->string('number')->limit(40, '')->toString());
        $known = CertificateNumber::read($typed);

        return view('certificates.verify', [
            'typed' => $typed,
            'certificate' => $known === null ? null : Certificate::query()->where('number', $known)->first(),
        ]);
    }

    /** One's own, whatever happened to the membership; or that of someone whose records one may see in the open practice. */
    private function maySee(User $user, Certificate $certificate): bool
    {
        return $certificate->user_id === $user->id
            || ($this->context->current()?->id === $certificate->company_id && $this->people->visible($user, $certificate->company_id)->where('user_id', $certificate->user_id)->exists());
    }
}
