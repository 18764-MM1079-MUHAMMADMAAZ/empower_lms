<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/** Turns our own views into PDF. Nothing is loaded from the network or from other folders. */
class PdfDocument
{
    /**
     * @param  array<string, mixed>  $data
     * @param  string|list<float>  $paper  a name, or [0, 0, width, height] in points
     */
    public static function make(string $view, array $data, string $orientation = 'portrait', string|array $paper = 'letter'): string
    {
        File::ensureDirectoryExists(storage_path('fonts'));

        return Pdf::setOption([
            'chroot' => public_path('images'),
            'allowed_protocols' => ['data://' => ['rules' => []], 'file://' => ['rules' => []]],
            'enable_remote' => false,
            'enable_php' => false,
            'enable_javascript' => false,
            'enable_font_subsetting' => true,
            // Has the letters of most European languages.
            'default_font' => 'DejaVu Sans',
        ])->loadView($view, $data)->setPaper($paper, $orientation)->output();
    }
}
