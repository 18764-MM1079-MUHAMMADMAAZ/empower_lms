<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use ZipArchive;

/** Makes small SCORM packages. */
trait BuildsPackages
{
    /** @param  array<string, string>  $files  content by path */
    private function zip(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'scorm');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('course.zip', $content);
    }

    /** @param  array<string, string>  $files  more of them, or other content */
    private function package(array $files = [], string $item = '', string $version = '1.2'): UploadedFile
    {
        return $this->zip(['imsmanifest.xml' => $this->manifest('<item identifier="I1" identifierref="R1"><title>Part</title>'.$item.'</item>', version: $version), 'content/index.html' => '<h1>Welcome</h1>', 'content/app.js' => 'let a;', ...$files]);
    }

    private function manifest(string $items, string $resources = '<resource identifier="R1" type="webcontent" adlcp:scormtype="sco" href="content/index.html?lang=en"/>', string $version = '1.2'): string
    {
        return '<?xml version="1.0"?><manifest identifier="M" xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2" xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2"><metadata><schema>ADL SCORM</schema><schemaversion>'.$version.'</schemaversion></metadata>'
            .'<organizations default="O1"><organization identifier="O1"><title>Course</title>'.$items.'</organization></organizations><resources>'.$resources.'</resources></manifest>';
    }
}
