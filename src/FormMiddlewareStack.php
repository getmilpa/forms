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

use Milpa\WebSecurity\CsrfMiddleware;
use Milpa\WebSecurity\FileCsrfTokenStore;
use Milpa\WebSecurity\OpaqueSessionMiddleware;
use Milpa\WebSecurity\PathMatcher;
use Milpa\WebSecurity\SessionCookiePolicy;
use Milpa\WebSecurity\SessionHardeningMiddleware;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;

/**
 * Builds the canonical per-route PSR-15 middleware stack for a public CSRF-protected web form:
 *
 * 1. {@see OpaqueSessionMiddleware} — mints/reads `milpa.session_id` strictly on matched form paths;
 * 2. {@see SessionHardeningMiddleware} — attaches hardened cookie attributes and security headers;
 * 3. {@see CsrfMiddleware} — issues hidden `_csrf` tokens on `GET` and rejects unsafe requests missing
 *    or mismatching the synchronizer token with `403 Forbidden`.
 *
 * Attach the returned list directly to a plugin {@see \Milpa\Http\Routing\Route}'s `$middleware`
 * parameter so the form works without editing `config/http.php` and sibling routes (such as `/ping`)
 * stay completely stateless with zero cookies or store touches.
 */
final class FormMiddlewareStack
{
    /**
     * Build the ordered session + hardening + CSRF middleware list scoped to one path prefix.
     *
     * The path the route declares can be passed as it is, with its `{parameters}` and with or without a last slash.
     *
     * @return list<MiddlewareInterface>
     *
     * @throws \InvalidArgumentException when the path prefix, store path, or TTL is invalid
     */
    public static function forPath(
        string $pathPrefix,
        string $csrfStorePath,
        ResponseFactoryInterface $responseFactory,
        int $ttlSeconds = 1800,
        ?SessionCookiePolicy $cookiePolicy = null,
    ): array {
        return self::forPaths([$pathPrefix], $csrfStorePath, $responseFactory, $ttlSeconds, $cookiePolicy);
    }

    /**
     * Build the ordered session + hardening + CSRF middleware list scoped to one or more path prefixes.
     *
     * A prefix covers its path and everything below it. One with a `{parameter}` covers from the last segment written
     * before it: `/units/{unit}/book` covers `/units` and what is below.
     *
     * @param list<string> $pathPrefixes
     *
     * @return list<MiddlewareInterface>
     *
     * @throws \InvalidArgumentException when any path prefix, store path, or TTL is invalid
     */
    public static function forPaths(
        array $pathPrefixes,
        string $csrfStorePath,
        ResponseFactoryInterface $responseFactory,
        int $ttlSeconds = 1800,
        ?SessionCookiePolicy $cookiePolicy = null,
    ): array {
        if ($pathPrefixes === []) {
            throw new \InvalidArgumentException('At least one path prefix is required for FormMiddlewareStack.');
        }

        $normalized = [];
        foreach ($pathPrefixes as $prefix) {
            $trimmed = trim($prefix);
            if (
                $trimmed === ''
                || !str_starts_with($trimmed, '/')
                || str_contains($trimmed, '?')
                || str_contains($trimmed, '#')
                || preg_match('/\s/', $trimmed) === 1
            ) {
                throw new \InvalidArgumentException(
                    \sprintf('Form middleware path prefix "%s" must be a literal path starting with "/".', $prefix),
                );
            }
            $normalized[] = self::literal($trimmed);
        }

        if (trim($csrfStorePath) === '') {
            throw new \InvalidArgumentException('CSRF token store path cannot be empty.');
        }
        if ($ttlSeconds < 1) {
            throw new \InvalidArgumentException('CSRF token TTL must be at least 1 second.');
        }

        $policy = $cookiePolicy ?? new SessionCookiePolicy();
        $matcher = new PathMatcher(onlyPrefixes: $normalized);
        $store = new FileCsrfTokenStore($csrfStorePath, ttlSeconds: $ttlSeconds);

        return [
            new OpaqueSessionMiddleware(policy: $policy, matcher: $matcher),
            new SessionHardeningMiddleware(policy: $policy, matcher: $matcher),
            new CsrfMiddleware($store, $responseFactory, matcher: $matcher),
        ];
    }

    /**
     * The part of a declared path that every request for it carries.
     *
     * A router fills `{parameters}` and serves a path with or without its last slash; the matcher takes literal text.
     */
    private static function literal(string $path): string
    {
        $parameter = strpos($path, '{');
        $written = $parameter === false ? $path : substr($path, 0, (int) strrpos(substr($path, 0, $parameter), '/'));

        return rtrim($written, '/') ?: '/';
    }
}
