<?php

namespace App\Modules\Scorm\Services;

use App\Modules\Scorm\Models\ScormPackage;
use LogicException;

/**
 * Signed addresses of the player. The content host has no sign-in, so the address itself says what may
 * be opened, until when, and from where. Give one only to someone who may see the lesson.
 */
class PackageLink
{
    private const int HOURS = 8;

    public function __construct(private readonly ContentHost $host) {}

    /** @param  string  $parent  origin of the LMS page that shows the player */
    public function to(ScormPackage $package, string $parent): string
    {
        $origin = $this->host->origin() ?? throw new LogicException('Packages need COURSES_CONTENT_URL.');
        $content = rtrim(strtr(base64_encode((string) json_encode([$package->id, $package->checksum, now()->addHours(self::HOURS)->getTimestamp(), $parent])), '+/', '-_'), '=');

        return $origin.route('package.player', ['token' => $content.'.'.$this->sign($content)], absolute: false);
    }

    /** @return array{ScormPackage, string}|null the package and the LMS page's origin */
    public function open(string $token): ?array
    {
        [$content, $signature] = [...explode('.', $token, 2), ''];

        if (! hash_equals($this->sign($content), $signature)) {
            return null;
        }

        [$id, $checksum, $until, $parent] = json_decode((string) base64_decode(strtr($content, '-_', '+/')), true);
        // A replaced package has other files, so its old addresses end.
        $package = $until < now()->getTimestamp() ? null : ScormPackage::query()->where('checksum', $checksum)->find($id);

        return $package === null ? null : [$package, $parent];
    }

    private function sign(string $content): string
    {
        return hash_hmac('sha256', 'scorm-package|'.$content, (string) config('app.key'));
    }
}
