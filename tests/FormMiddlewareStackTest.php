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

use Milpa\Command\Operation;
use Milpa\Forms\FormMiddlewareStack;
use Milpa\Forms\OperationFormHandler;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class FormMiddlewareStackTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/milpa-form-stack-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0o700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function testPerRouteStackProtectsFormWithCsrfAndLocalizedValidationWhileKeepingPingStateless(): void
    {
        $psr17 = new Psr17Factory();
        $storePath = $this->dir . '/rentals-csrf.json';
        $stack = FormMiddlewareStack::forPath('/rentals/book', $storePath, $psr17);

        $executions = [];
        $operation = new Operation(
            name: 'rental:book',
            description: 'Book a rental unit.',
            handler: static fn (array $input): array => ['ok' => true, 'input' => $input],
            inputSchema: [
                'type' => 'object',
                'required' => ['unit_id', 'starts_on'],
                'properties' => [
                    'unit_id' => ['type' => 'string', 'minLength' => 1],
                    'starts_on' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                ],
            ],
            mutating: true,
        );
        $formHandler = new OperationFormHandler(
            $operation,
            static function (Operation $op, array $values) use (&$executions, $psr17): ResponseInterface {
                $executions[] = $values;
                $res = $psr17->createResponse(201)->withHeader('Content-Type', 'application/json');
                $res->getBody()->write(json_encode(['ok' => true, 'values' => $values], \JSON_THROW_ON_ERROR));

                return $res;
            },
            $psr17,
            documentTitle: 'Book rental',
        );

        // 1. Sibling route (/ping) stays completely stateless: zero Set-Cookie, zero CSRF store writes.
        $pingHandler = new class ($psr17) implements RequestHandlerInterface {
            public function __construct(private readonly Psr17Factory $psr17)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $res = $this->psr17->createResponse(200);
                $res->getBody()->write('pong');

                return $res;
            }
        };
        $ping = $this->dispatch($stack, $pingHandler, new ServerRequest('GET', '/ping'));
        self::assertSame(200, $ping->getStatusCode());
        self::assertSame('', $ping->getHeaderLine('Set-Cookie'));
        self::assertFileDoesNotExist($storePath, 'unmatched route must not touch CSRF store');

        // 2. GET /rentals/book renders HTML form with hidden _csrf token and hardened session cookie.
        $get = $this->dispatch($stack, $formHandler, new ServerRequest('GET', '/rentals/book'));
        self::assertSame(200, $get->getStatusCode());
        $html = (string) $get->getBody();
        self::assertStringContainsString('<form', $html);
        $csrfToken = self::extractCsrfToken($html);
        $cookies = self::extractCookie($get->getHeaderLine('Set-Cookie'));

        // 3. POST without CSRF token fails closed with 403 and zero executions.
        $noCsrf = $this->dispatch(
            $stack,
            $formHandler,
            (new ServerRequest('POST', '/rentals/book'))
                ->withCookieParams($cookies)
                ->withParsedBody(['unit_id' => 'u1', 'starts_on' => '2031-04-08']),
        );
        self::assertSame(403, $noCsrf->getStatusCode());
        self::assertCount(0, $executions);

        // 4. POST with valid CSRF and invalid date returns 422 localized in Spanish, zero executions.
        $invalidEs = $this->dispatch(
            $stack,
            $formHandler,
            (new ServerRequest('POST', '/rentals/book'))
                ->withCookieParams($cookies)
                ->withHeader('Accept-Language', 'es-MX,es;q=0.9')
                ->withParsedBody(['_csrf' => $csrfToken, 'unit_id' => 'u1', 'starts_on' => 'not-a-date']),
        );
        self::assertSame(422, $invalidEs->getStatusCode());
        self::assertCount(0, $executions);
        $esBody = (string) $invalidEs->getBody();

        // Refresh CSRF token (synchronizer token is consumed/rotated cleanly per request).
        $get2 = $this->dispatch(
            $stack,
            $formHandler,
            (new ServerRequest('GET', '/rentals/book'))->withCookieParams($cookies),
        );
        $csrfToken2 = self::extractCsrfToken((string) $get2->getBody());

        // 5. POST with valid CSRF and invalid date returns 422 localized in English, zero executions.
        $invalidEn = $this->dispatch(
            $stack,
            $formHandler,
            (new ServerRequest('POST', '/rentals/book'))
                ->withCookieParams($cookies)
                ->withHeader('Accept-Language', 'en-US,en;q=0.9')
                ->withParsedBody(['_csrf' => $csrfToken2, 'unit_id' => 'u1', 'starts_on' => 'not-a-date']),
        );
        self::assertSame(422, $invalidEn->getStatusCode());
        self::assertCount(0, $executions);
        self::assertNotSame($esBody, (string) $invalidEn->getBody(), 'ES and EN validation errors must be localized');

        // 6. POST with valid CSRF and valid input reaches executor once and returns 201.
        $get3 = $this->dispatch(
            $stack,
            $formHandler,
            (new ServerRequest('GET', '/rentals/book'))->withCookieParams($cookies),
        );
        $csrfToken3 = self::extractCsrfToken((string) $get3->getBody());

        $valid = $this->dispatch(
            $stack,
            $formHandler,
            (new ServerRequest('POST', '/rentals/book'))
                ->withCookieParams($cookies)
                ->withParsedBody(['_csrf' => $csrfToken3, 'unit_id' => 'u1', 'starts_on' => '2031-04-08']),
        );
        self::assertSame(201, $valid->getStatusCode());
        self::assertSame([['unit_id' => 'u1', 'starts_on' => '2031-04-08']], $executions);
    }

    private static function extractCsrfToken(string $html): string
    {
        if (preg_match('/name="_csrf"\s+value="([^"]+)"/', $html, $match) !== 1) {
            self::fail('Expected hidden _csrf input in form HTML: ' . $html);
        }

        return $match[1];
    }

    /** @return array<string, string> */
    private static function extractCookie(string $setCookie): array
    {
        if (preg_match('/^([^=]+)=([^;]+)/', $setCookie, $match) !== 1) {
            self::fail('Expected Set-Cookie header, got: ' . $setCookie);
        }

        return [$match[1] => $match[2]];
    }

    /** @return iterable<string, array{0: list<string>, 1: string, 2: int}> */
    public static function invalidConfigs(): iterable
    {
        yield 'empty prefixes' => [[], '/tmp/csrf.json', 1800];
        yield 'relative prefix' => [['rentals/book'], '/tmp/csrf.json', 1800];
        yield 'prefix with query' => [['/rentals/book?x=1'], '/tmp/csrf.json', 1800];
        yield 'prefix with fragment' => [['/rentals/book#top'], '/tmp/csrf.json', 1800];
        yield 'prefix with whitespace' => [['/rentals book'], '/tmp/csrf.json', 1800];
        yield 'empty store path' => [['/rentals/book'], '   ', 1800];
        yield 'zero ttl' => [['/rentals/book'], '/tmp/csrf.json', 0];
    }

    /** @param list<string> $prefixes */
    #[DataProvider('invalidConfigs')]
    public function testForPathsFailsClosedOnInvalidConfiguration(array $prefixes, string $storePath, int $ttl): void
    {
        $this->expectException(\InvalidArgumentException::class);

        FormMiddlewareStack::forPaths($prefixes, $storePath, new Psr17Factory(), ttlSeconds: $ttl);
    }

    /** @param list<MiddlewareInterface> $middlewares */
    private function dispatch(
        array $middlewares,
        RequestHandlerInterface $terminal,
        ServerRequestInterface $request,
    ): ResponseInterface {
        $next = $terminal;
        foreach (array_reverse($middlewares) as $middleware) {
            $inner = $next;
            $next = new class ($middleware, $inner) implements RequestHandlerInterface {
                public function __construct(
                    private readonly MiddlewareInterface $middleware,
                    private readonly RequestHandlerInterface $inner,
                ) {
                }

                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return $this->middleware->process($request, $this->inner);
                }
            };
        }

        return $next->handle($request);
    }
}
