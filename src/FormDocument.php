<?php

/**
 * This file is part of milpa/forms — opt-in web form binding, CSRF, and localized validation over Operation schemas.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/forms
 */

declare(strict_types=1);

namespace Milpa\Forms;

/**
 * Opt-in accessible HTML5 document shell for standalone form pages.
 *
 * Wraps a rendered `<form>` fragment (or confirmation markup) with `<!doctype html>`, `<html lang>`,
 * viewport meta, `<title>`, `<main>`, and `<h1>` landmarks so standalone form endpoints pass
 * accessibility audits out of the box while embedded consumers keep using raw fragments.
 */
final readonly class FormDocument
{
    /**
     * Wraps `$bodyHtml` inside an escaped, landmark-complete HTML5 document.
     *
     * @throws \InvalidArgumentException when `$iconHref` is non-empty and not a safe same-origin path
     */
    public static function wrap(
        string $title,
        string $bodyHtml,
        string $lang = 'en',
        ?string $notice = null,
        ?string $iconHref = null,
    ): string {
        $cleanLang = preg_replace('/[^a-zA-Z0-9-]/', '', trim($lang));
        $langAttr = \is_string($cleanLang) && $cleanLang !== '' ? $cleanLang : 'en';
        $escTitle = self::esc($title);
        $noticeHtml = $notice !== null && trim($notice) !== ''
            ? "\n<p>" . self::esc(trim($notice)) . '</p>'
            : '';
        $validatedIcon = self::validateIconHref($iconHref);
        $iconHtml = '';
        if ($validatedIcon !== null) {
            $iconPath = explode('?', explode('#', $validatedIcon, 2)[0], 2)[0];
            $typeAttr = str_ends_with(strtolower($iconPath), '.svg') ? ' type="image/svg+xml"' : '';
            $iconHtml = '<link rel="icon"' . $typeAttr . ' href="' . self::esc($validatedIcon) . "\">\n";
        }

        return "<!doctype html>\n"
            . '<html lang="' . self::esc($langAttr) . "\">\n"
            . "<head>\n"
            . "<meta charset=\"utf-8\">\n"
            . "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n"
            . "<title>{$escTitle}</title>\n"
            . $iconHtml
            . "</head>\n"
            . "<body>\n"
            . "<main>\n"
            . "<h1>{$escTitle}</h1>{$noticeHtml}\n"
            . $bodyHtml . "\n"
            . "</main>\n"
            . "</body>\n"
            . "</html>\n";
    }

    /**
     * Validates an optional document icon href fail-closed as a same-origin path.
     *
     * Returns `null` when `$iconHref` is `null` or whitespace-only; otherwise requires a leading
     * single `/` with zero ASCII control characters, whitespace, quotes, angle brackets, or backslashes.
     *
     * @throws \InvalidArgumentException when `$iconHref` violates the same-origin path contract
     */
    public static function validateIconHref(?string $iconHref): ?string
    {
        if ($iconHref === null || trim($iconHref) === '') {
            return null;
        }

        if (
            !str_starts_with($iconHref, '/')
            || str_starts_with($iconHref, '//')
            || preg_match('/[\x00-\x20\x7F"\'<>\\\\]|\s/u', $iconHref) !== 0
        ) {
            throw new \InvalidArgumentException(
                'Form document iconHref must be a same-origin path starting with "/" without whitespace, control characters, quotes, or angle brackets.',
            );
        }

        return $iconHref;
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
