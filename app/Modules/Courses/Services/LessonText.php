<?php

namespace App\Modules\Courses\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Keeps plain formatting and links, and removes everything else a browser could run or load. */
class LessonText
{
    public const MAX_BYTES = 200_000;

    public function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            // Text inside unknown elements stays, for example when someone pastes from a web page.
            ->defaultAction(HtmlSanitizerAction::Block)
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks(false)
            ->withMaxInputLength(self::MAX_BYTES);

        foreach (['script', 'style', 'template', 'noscript', 'iframe', 'object', 'embed', 'svg', 'math', 'head', 'title', 'textarea', 'select', 'button', 'audio', 'video', 'canvas'] as $element) {
            $config = $config->dropElement($element);
        }

        foreach (['p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote'] as $element) {
            $config = $config->allowElement($element);
        }

        $config = $config->allowElement('a', ['href'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank');

        return trim((new HtmlSanitizer($config))->sanitize($html));
    }

    public function isEmpty(string $cleanHtml): bool
    {
        return preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode(strip_tags($cleanHtml))) === '';
    }
}
