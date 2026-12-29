<?php

namespace App\Modules\Scorm\Data;

/** What imsmanifest.xml says about the one part that people work through. */
final readonly class PackageManifest
{
    /**
     * @param  '1.2'|'2004'  $version
     * @param  string  $launchPath  inside the package
     * @param  string|null  $launchQuery  with its ? or #
     * @param  float|null  $passingScore  in percent
     */
    public function __construct(
        public string $version,
        public string $launchPath,
        public ?string $launchQuery = null,
        public ?string $launchData = null,
        public ?float $passingScore = null,
    ) {}
}
