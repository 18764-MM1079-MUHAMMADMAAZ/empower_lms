<?php

namespace App\Modules\Integrations\Moodle\Services;

use App\Modules\Integrations\Moodle\Data\ExportFormat;

/** The script that somebody runs on the Moodle server. */
class ExportTool
{
    public const string FILE_NAME = 'empower-moodle-export.php';

    public function script(): string
    {
        $json = fn (array $list): string => addcslashes(json_encode($list, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\\'");

        return strtr(file_get_contents(resource_path('moodle/export.php')), [
            '__TABLES__' => $json(ExportFormat::TABLES),
            '__ONLY__' => $json(ExportFormat::ONLY),
            '__FACTS__' => $json(ExportFormat::FACTS),
            '__NAME__' => ExportFormat::NAME,
            '__VERSION__' => (string) ExportFormat::VERSION,
        ]);
    }
}
