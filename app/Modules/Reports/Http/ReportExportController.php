<?php

namespace App\Modules\Reports\Http;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Models\ReportExport;
use App\Modules\Reports\Services\ReportAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Only for the person who asked for the file, and only while they may still see what is in it. */
class ReportExportController extends Controller
{
    public function __invoke(Request $request, ReportExport $export, ReportAccess $access): StreamedResponse
    {
        abort_unless($access->canOpen($request->user(), $export), 404);

        return Storage::disk(ReportExport::DISK)->download($export->path, str($export->kind->label())->slug().'-'.$export->created_at->local()->format('Y-m-d').'.'.$export->format->value, [
            'Content-Type' => $export->format->mime(),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
