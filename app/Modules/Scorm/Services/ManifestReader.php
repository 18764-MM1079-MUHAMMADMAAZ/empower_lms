<?php

namespace App\Modules\Scorm\Services;

use App\Modules\Scorm\Data\PackageManifest;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Validation\ValidationException;

/** Reads imsmanifest.xml. Names are compared without their namespace, because makers write them in many ways. */
class ManifestReader
{
    /** @throws ValidationException */
    public function read(string $xml): PackageManifest
    {
        // Nothing in a manifest needs entities, and they can be used for attacks.
        $document = new DOMDocument;

        if (stripos($xml, '<!ENTITY') !== false || ! @$document->loadXML($xml, LIBXML_NONET)) {
            $this->refuse('The file imsmanifest.xml in this package cannot be read.');
        }

        $path = new DOMXPath($document);
        $default = $this->text($path, '//*[local-name()="organizations"]/@default');
        $organization = collect($path->query('//*[local-name()="organizations"]/*[local-name()="organization"]'))
            ->sortByDesc(fn (DOMElement $one): bool => $one->getAttribute('identifier') === $default)->first();
        $parts = [];

        foreach ($organization === null ? [] : $path->query('.//*[local-name()="item"][@identifierref]', $organization) as $item) {
            $resource = collect($path->query('//*[local-name()="resources"]/*[local-name()="resource"]'))->first(fn (DOMElement $one): bool => $one->getAttribute('identifier') === $item->getAttribute('identifierref'));

            if ($resource !== null && $resource->getAttribute('href') !== '' && $this->kind($resource) !== 'asset') {
                $parts[] = [$item, $resource];
            }
        }

        if (count($parts) !== 1) {
            $this->refuse($parts === [] ? 'This package does not tell the LMS when someone has finished, so it cannot be used as a lesson.'
                : 'This package has '.count($parts).' separate parts. Ask its maker for a package with one part, or for one package for each part.');
        }

        [$item, $resource] = $parts[0];
        // The attribute xml:base says in which folder the address begins.
        $href = $this->base($resource->parentNode).$this->base($resource).trim($resource->getAttribute('href'));
        $href = (string) preg_replace('#(\A|/)(?:\./)+#', '$1', $href);
        $split = strcspn($href, '?#');
        $query = substr($href, $split);
        $parameters = ltrim(trim($item->getAttribute('parameters')), '?&');

        if (preg_match('#\A(?:[a-z][a-z0-9+.-]*:|//)#i', $href) === 1) {
            $this->refuse('This package only points to another website. The LMS needs the content itself.');
        }

        if ($parameters !== '') {
            $query .= match (true) {
                str_starts_with($parameters, '#') => $parameters,
                str_contains($query, '?') => '&'.$parameters,
                default => '?'.$parameters,
            };
        }

        if (mb_strlen($query) > 1000) {
            $this->refuse('The file imsmanifest.xml in this package cannot be read.');
        }

        return new PackageManifest(
            version: $this->version($path, $document),
            launchPath: rawurldecode(substr($href, 0, $split)),
            launchQuery: $query === '' ? null : $query,
            launchData: mb_substr($this->text($path, './*[translate(local-name(), "DFLMS", "dflms")="datafromlms"]', $item), 0, 4096) ?: null,
            passingScore: $this->passingScore($path, $item),
        );
    }

    private function version(DOMXPath $path, DOMDocument $document): string
    {
        $named = $this->text($path, '/*/*[local-name()="metadata"]/*[local-name()="schemaversion"]');

        return match (true) {
            str_starts_with($named, '1.2') => '1.2',
            str_contains($named, '2004') || str_contains($named, '1.3') => '2004',
            default => str_contains((string) $document->saveXML($document->documentElement), 'adlcp_v1p3') ? '2004' : '1.2',
        };
    }

    private function passingScore(DOMXPath $path, DOMElement $item): ?float
    {
        $score = $this->text($path, './*[translate(local-name(), "S", "s")="masteryscore"]', $item);

        if (is_numeric($score)) {
            return min(100.0, max(0.0, (float) $score));
        }

        // SCORM 2004 counts from -1 to 1.
        $measure = $this->text($path, './*[local-name()="sequencing"]//*[local-name()="primaryObjective"][@satisfiedByMeasure="true"]/*[local-name()="minNormalizedMeasure"]', $item);

        return is_numeric($measure) ? min(100.0, max(0.0, 100 * (float) $measure)) : null;
    }

    private function kind(DOMElement $resource): string
    {
        foreach ($resource->attributes as $attribute) {
            if (strcasecmp($attribute->localName, 'scormType') === 0) {
                return strtolower(trim($attribute->value));
            }
        }

        return '';
    }

    private function base(?DOMNode $element): string
    {
        return $element instanceof DOMElement ? $element->getAttributeNS('http://www.w3.org/XML/1998/namespace', 'base') : '';
    }

    private function text(DOMXPath $path, string $query, ?DOMNode $from = null): string
    {
        return trim((string) $path->query($query, $from)->item(0)?->nodeValue);
    }

    /** @throws ValidationException */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
