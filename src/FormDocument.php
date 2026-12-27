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

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Opt-in accessible HTML5 document shell for standalone form pages.
 *
 * Wraps a rendered `<form>` fragment (or confirmation markup) with `<!doctype html>`, `<html lang>`,
 * viewport meta, `<title>`, optional same-origin `<link rel="icon">` and `<link rel="stylesheet">`
 * references, `<main>`, and `<h1>` landmarks so standalone form endpoints pass accessibility and
 * strict Content-Security-Policy audits out of the box while embedded consumers keep using raw fragments.
 */
final readonly class FormDocument
{
    /** Canonical filename of the token-aware standalone form stylesheet shipped by this package. */
    public const string STYLESHEET = 'milpa-form.css';

    /**
     * Wraps `$bodyHtml` inside an escaped, landmark-complete HTML5 document.
     *
     * @param list<string> $stylesheets optional same-origin stylesheet paths linked in `<head>`
     *
     * @throws \InvalidArgumentException when `$iconHref` or any stylesheet path violates the same-origin path contract
     */
    public static function wrap(
        string $title,
        string $bodyHtml,
        string $lang = 'en',
        ?string $notice = null,
        ?string $iconHref = null,
        array $stylesheets = [],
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
        $stylesHtml = '';
        foreach (self::validateStylesheets($stylesheets) as $href) {
            $stylesHtml .= '<link rel="stylesheet" href="' . self::esc($href) . "\">\n";
        }

        return "<!doctype html>\n"
            . '<html lang="' . self::esc($langAttr) . "\">\n"
            . "<head>\n"
            . "<meta charset=\"utf-8\">\n"
            . "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n"
            . "<title>{$escTitle}</title>\n"
            . $iconHtml
            . $stylesHtml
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
     * Returns the absolute filesystem path of the shipped standalone form stylesheet.
     */
    public static function stylesheetPath(): string
    {
        return \dirname(__DIR__) . '/resources/' . self::STYLESHEET;
    }

    /**
     * Returns the CSS text of the shipped standalone form stylesheet.
     */
    public static function stylesheetCss(): string
    {
        return (string) file_get_contents(self::stylesheetPath());
    }

    /**
     * Builds a PSR-7 `200 OK` CSS response serving the shipped standalone form stylesheet.
     */
    public static function stylesheetResponse(ResponseFactoryInterface $responses): ResponseInterface
    {
        $response = $responses->createResponse(200)
            ->withHeader('Content-Type', 'text/css; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=3600')
            ->withHeader('X-Content-Type-Options', 'nosniff');
        $response->getBody()->write(self::stylesheetCss());

        return $response;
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
        return self::validateSameOriginPath($iconHref, 'iconHref');
    }

    /**
     * Validates a list of optional stylesheet paths fail-closed as same-origin paths, dropping blanks and duplicates.
     *
     * @param list<string> $stylesheets
     *
     * @return list<string>
     *
     * @throws \InvalidArgumentException when any non-empty stylesheet path violates the same-origin path contract
     */
    public static function validateStylesheets(array $stylesheets): array
    {
        $valid = [];
        foreach ($stylesheets as $href) {
            $checked = self::validateSameOriginPath($href, 'stylesheet href');
            if ($checked !== null && !\in_array($checked, $valid, true)) {
                $valid[] = $checked;
            }
        }

        return $valid;
    }

    /**
     * @throws \InvalidArgumentException when `$href` violates the same-origin path contract
     */
    private static function validateSameOriginPath(?string $href, string $label): ?string
    {
        if ($href === null || trim($href) === '') {
            return null;
        }

        if (
            !str_starts_with($href, '/')
            || str_starts_with($href, '//')
            || preg_match('/[\x00-\x20\x7F"\'<>\\\\]|\s/u', $href) !== 0
        ) {
            throw new \InvalidArgumentException(
                "Form document {$label} must be a same-origin path starting with \"/\" without whitespace, control characters, quotes, or angle brackets.",
            );
        }

        return $href;
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
