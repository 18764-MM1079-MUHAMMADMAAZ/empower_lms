<?php

namespace App\Modules\Integrations\Moodle\Http;

use App\Http\Controllers\Controller;
use App\Modules\Integrations\Moodle\Services\ExportTool;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportToolController extends Controller
{
    public function __invoke(ExportTool $tool): StreamedResponse
    {
        return response()->streamDownload(fn () => print $tool->script(), ExportTool::FILE_NAME, ['Content-Type' => 'application/octet-stream']);
    }
}
