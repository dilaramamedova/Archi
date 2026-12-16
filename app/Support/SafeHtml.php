<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * HTML a seller (or an admin's rich editor) wrote, made safe to print with {!! !!}: the
 * safe formatting elements stay, scripts / event handlers / javascript: links go. A plain-text
 * description (the seller form is a textarea) keeps its line breaks.
 *
 * Pre-launch QA (16.12.2026): `{!! $product->description !!}` ran a seller's <img onerror>.
 */
final class SafeHtml
{
    private static ?HtmlSanitizer $sanitizer = null;

    public static function render(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }

        // No tags at all: plain text from a textarea — escape it and keep the lines.
        if ($html === strip_tags($html)) {
            return nl2br(e($html));
        }

        return self::sanitizer()->sanitize($html);
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
                ->allowRelativeLinks()
                ->allowMediaSchemes(['https', 'http'])
                ->allowRelativeMedias()
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
        );
    }
}
