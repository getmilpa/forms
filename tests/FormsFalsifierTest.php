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

namespace Milpa\Forms\Tests;

use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Operation;
use Milpa\Forms\FormHtmlRenderer;
use Milpa\Forms\LocaleErrorTranslator;
use Milpa\Forms\OperationFormBinder;
use Milpa\Forms\OperationFormHandler;
use Milpa\Live\Schema\FieldError;
use Milpa\WebSecurity\CsrfMiddleware;
use Milpa\WebSecurity\InMemoryCsrfTokenStore;
use Milpa\WebSecurity\PathMatcher;
use Milpa\WebSecurity\SessionCookiePolicy;
use Milpa\WebSecurity\SessionHardeningMiddleware;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * F4.3 falsifier and contract tests for opt-in web forms (`decisions/0649`, row `10d`).
 *
 * Proves:
 * 1. CSRF-protected form route refuses forged/missing `_csrf` with `403`, rejects invalid Operation schema
 *    inputs with `422` + localized Spanish/English XSS-escaped error alerts without calling the executor,
 *    and coerces valid form submissions into exact typed Operation inputs.
 * 2. Stateless tiny route (`/ping`) passing through the same web middleware stack receives ZERO cookies,
 *    ZERO session state, and ZERO CSRF tokens.
 */
final class FormsFalsifierTest extends TestCase
{
    public function testOperationFormBindingCsrfLocalizedErrorsAndZeroStateOnStatelessPing(): void
    {
        $factory = new Psr17Factory();
        $operation = new Operation(
            name: 'tickets:create',
            description: 'Create a support ticket',
            handler: static fn (array $input): array => ['ok' => true, 'input' => $input],
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'Título', 'minLength' => 3],
                    'priority' => ['type' => 'string', 'description' => 'Prioridad', 'enum' => ['low', 'high']],
                    'seats' => ['type' => 'integer', 'description' => 'Plazas', 'minimum' => 1],
                    'urgent' => ['type' => 'boolean', 'description' => 'Urgente'],
                ],
                'required' => ['title', 'priority', 'seats'],
            ],
            mutating: true,
            effects: EffectProfile::unclassified(),
        );

        $recorder = new class () {
            /** @var array<string, mixed>|null */
            public ?array $last = null;
        };
        $formHandler = new OperationFormHandler(
            operation: $operation,
            executor: static function (Operation $op, array $values) use ($recorder): ResponseInterface {
                $recorder->last = ['op' => $op->name, 'values' => $values];

                return new Response(201, ['Content-Type' => 'application/json'], json_encode($recorder->last, \JSON_THROW_ON_ERROR));
            },
            responseFactory: $factory,
            submitLabel: 'Guardar',
        );

        $matcher = new PathMatcher(onlyPrefixes: ['/forms'], excludePaths: ['/ping']);
        $csrfStore = new InMemoryCsrfTokenStore();
        $csrf = new CsrfMiddleware($csrfStore, $factory, matcher: $matcher);
        $session = new SessionHardeningMiddleware(new SessionCookiePolicy(), matcher: $matcher);

        $pingHandler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200, ['Content-Type' => 'text/plain'], 'pong');
            }
        };

        // 1. Stateless /ping through the SAME CSRF + Session middlewares gains ZERO cookies or state!
        $pingResponse = $csrf->process(
            new ServerRequest('GET', '/ping'),
            new class ($session, $pingHandler) implements RequestHandlerInterface {
                public function __construct(
                    private readonly SessionHardeningMiddleware $session,
                    private readonly RequestHandlerInterface $inner,
                ) {
                }

                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return $this->session->process($request, $this->inner);
                }
            },
        );
        self::assertSame(200, $pingResponse->getStatusCode());
        self::assertSame([], $pingResponse->getHeader('Set-Cookie'));
        self::assertSame('pong', (string) $pingResponse->getBody());

        // 2. GET /forms/tickets renders escaped HTML form carrying hidden _csrf token.
        $getRes = $csrf->process(
            (new ServerRequest('GET', '/forms/tickets', ['Accept-Language' => 'es-MX,es;q=0.9']))
                ->withAttribute('milpa.session_id', 'sess-form'),
            $formHandler,
        );
        self::assertSame(200, $getRes->getStatusCode());
        $html = (string) $getRes->getBody();
        self::assertStringContainsString('data-operation="tickets:create"', $html);
        self::assertStringContainsString('name="_csrf"', $html);
        self::assertStringContainsString('<select id="field_priority"', $html);
        self::assertStringContainsString('type="checkbox"', $html);
        $token = $csrfStore->get('sess-form');
        self::assertNotNull($token);

        // 3. POST without CSRF fails closed 403; executor never called.
        $forged = $csrf->process(
            (new ServerRequest('POST', '/forms/tickets'))
                ->withAttribute('milpa.session_id', 'sess-form')
                ->withParsedBody(['title' => 'Valid title', 'priority' => 'high', 'seats' => '2']),
            $formHandler,
        );
        self::assertSame(403, $forged->getStatusCode());
        self::assertNull($recorder->last);

        // 4. POST with valid CSRF + invalid schema inputs (including XSS attempt) returns 422 with localized Spanish alerts!
        $invalid = $csrf->process(
            (new ServerRequest('POST', '/forms/tickets', ['Accept-Language' => 'es-MX']))
                ->withAttribute('milpa.session_id', 'sess-form')
                ->withParsedBody([
                    '_csrf' => $token,
                    'title' => '<x>',
                    'priority' => 'invalid',
                    'seats' => '0',
                ]),
            $formHandler,
        );
        self::assertSame(422, $invalid->getStatusCode());
        $errHtml = (string) $invalid->getBody();
        self::assertStringContainsString('Prioridad debe ser una de las opciones permitidas.', $errHtml);
        self::assertStringContainsString('Plazas está por debajo del mínimo permitido.', $errHtml);
        self::assertStringContainsString('&lt;x&gt;', $errHtml, 'submitted values are XSS-escaped');
        self::assertStringNotContainsString('<x>', $errHtml);
        self::assertNull($recorder->last, 'invalid submission never reaches executor');

        // 5. POST with valid CSRF + valid inputs coerces types ('4' -> int 4, '1' -> bool true) and executes!
        $valid = $csrf->process(
            (new ServerRequest('POST', '/forms/tickets', ['Accept-Language' => 'en']))
                ->withAttribute('milpa.session_id', 'sess-form')
                ->withParsedBody([
                    '_csrf' => $token,
                    'title' => 'Server alert',
                    'priority' => 'high',
                    'seats' => '4',
                    'urgent' => '1',
                ]),
            $formHandler,
        );
        self::assertSame(201, $valid->getStatusCode());
        self::assertSame([
            'op' => 'tickets:create',
            'values' => [
                'title' => 'Server alert',
                'priority' => 'high',
                'seats' => 4,
                'urgent' => true,
            ],
        ], $recorder->last);
    }

    /** Both ways of writing a catalog have the same type, so neither PHP nor PHPStan says which one a house wrote. */
    public function testACatalogWrittenByErrorCodeIsReadLikeOneWrittenByLocale(): void
    {
        $byLocale = new LocaleErrorTranslator([
            'en' => ['required' => 'Fill in {label}.', 'invalid_date' => 'Use YYYY-MM-DD.'],
            'es_MX' => ['required' => 'Llena {label}.'],
        ]);
        $byCode = new LocaleErrorTranslator([
            'required' => ['en' => 'Fill in {label}.', 'es_MX' => 'Llena {label}.'],
            'invalid_date' => ['en' => 'Use YYYY-MM-DD.'],
        ]);

        self::assertSame('Llena Unit.', $byCode->translate('Unit', new FieldError('required', 'raw'), 'es-MX'));
        foreach (['en', 'es', 'es-MX', 'fr'] as $locale) {
            foreach (['required', 'invalid_date', 'too_short', 'of_the_house'] as $code) {
                $error = new FieldError($code, 'raw');
                self::assertSame($byLocale->translate('Unit', $error, $locale), $byCode->translate('Unit', $error, $locale), $locale . ' ' . $code);
            }
        }
    }

    /** Whoever looks for a class finds it where the package is presented; FormMiddlewareStack shipped without a word there. */
    public function testTheReadmeNamesEveryPublicClass(): void
    {
        $root = \dirname(__DIR__);
        $readme = (string) file_get_contents($root . '/README.md');
        $classes = array_map(static fn (string $file): string => 'Milpa\\Forms\\' . basename($file, '.php'), glob($root . '/src/*.php') ?: []);
        /** @var array{extra: array{milpa: array{capability: array{unlocks: list<string>}}}} $composer */
        $composer = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, \JSON_THROW_ON_ERROR);

        self::assertNotSame([], $classes);
        self::assertEqualsCanonicalizing($classes, $composer['extra']['milpa']['capability']['unlocks']);
        self::assertSame([], array_values(array_filter($classes, static fn (string $class): bool => !str_contains($readme, '| `' . $class . '` |'))));
    }

    public function testJsonPayloadCustomLocaleFallbackAndMethodNotAllowed(): void
    {
        $factory = new Psr17Factory();
        $op = new Operation(
            name: 'items:add',
            description: 'Add item',
            handler: static fn (array $in): array => $in,
            inputSchema: [
                'type' => 'object',
                'properties' => ['code' => ['type' => 'string', 'description' => 'Code']],
                'required' => ['code'],
            ],
            effects: EffectProfile::readOnly(),
        );

        $translator = new LocaleErrorTranslator(['fr' => ['required' => '{label} est requis.']]);
        self::assertSame('Code est requis.', $translator->translate('Code', new FieldError('required', 'fallback'), 'fr-CA'));
        self::assertSame('raw fallback', $translator->translate('Code', new FieldError('custom_unknown', 'raw fallback'), 'en'));

        $binder = new OperationFormBinder(translator: $translator);
        $jsonReq = new ServerRequest('POST', '/forms/items', ['Content-Type' => 'application/json'], '{"code":"A-1"}');
        $bound = $binder->bindRequest($op, $jsonReq, 'fr');
        self::assertTrue($bound->isValid());
        self::assertSame(['code' => 'A-1'], $bound->values);

        // Invalid JSON body falls back to empty array and triggers localized French required error.
        $badJsonReq = new ServerRequest('POST', '/forms/items', ['Content-Type' => 'application/json'], 'not-json');
        $badBound = $binder->bindRequest($op, $badJsonReq, 'fr');
        self::assertFalse($badBound->isValid());
        self::assertSame(['Code est requis.'], $badBound->localizedErrors['code']);

        // Unsupported DELETE method returns 405 Method Not Allowed; custom localeResolver works.
        $handler = new OperationFormHandler(
            operation: $op,
            executor: static fn (): ResponseInterface => new Response(200),
            responseFactory: $factory,
            binder: $binder,
            renderer: new FormHtmlRenderer(),
            localeResolver: static fn (): string => 'fr',
        );
        self::assertSame(405, $handler->handle(new ServerRequest('DELETE', '/forms/items'))->getStatusCode());
        $res422 = $handler->handle(new ServerRequest('POST', '/forms/items'));
        self::assertSame(422, $res422->getStatusCode());
        self::assertStringContainsString('Code est requis.', (string) $res422->getBody());

        // Empty schema + initialView prefill + default English locale fallback render cleanly.
        $emptyOp = new Operation('empty:op', 'Empty', static fn (): array => [], null, false, false, [], null, null, null, null, null, null, EffectProfile::readOnly());
        $init = $binder->initialView($emptyOp);
        self::assertTrue($init->isValid());

        $defaultLocaleHandler = new OperationFormHandler(
            operation: $op,
            executor: static fn (): ResponseInterface => new Response(200),
            responseFactory: $factory,
        );
        $en422 = $defaultLocaleHandler->handle(new ServerRequest('POST', '/forms/items'));
        self::assertSame(422, $en422->getStatusCode());
        self::assertStringContainsString('Code is required.', (string) $en422->getBody());
        self::assertSame([], $init->values);
    }
}
