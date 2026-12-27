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

use Milpa\Command\Operation;
use Milpa\WebSecurity\CsrfMiddleware;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Opt-in PSR-15 web form handler bound to one explicitly exposed {@see Operation}.
 *
 * - `GET` renders the escaped HTML form (`200 OK`) carrying any CSRF token provided by upstream `CsrfMiddleware`.
 * - `POST` binds and validates the request against `$operation->inputSchema`:
 *   - invalid input returns `422 Unprocessable Entity` with localized field errors;
 *   - valid input delegates to `$executor($operation, $bound->values, $request)` so the host executes through
 *     its governed `OperationRunner` without ever bypassing authorization or consent (`decisions/0278`).
 * - Unsupported methods fail closed with `405 Method Not Allowed`.
 */
final readonly class OperationFormHandler implements RequestHandlerInterface
{
    /** @var \Closure(Operation, array<string, mixed>, ServerRequestInterface): ResponseInterface */
    private \Closure $executor;

    /** @var (\Closure(ServerRequestInterface): string)|null */
    private ?\Closure $localeResolver;

    /** @var (\Closure(ServerRequestInterface, Operation): array<string, list<FieldOption>>)|null */
    private ?\Closure $optionsResolver;

    /** @var list<string> */
    private array $stylesheets;

    /**
     * @param callable(Operation, array<string, mixed>, ServerRequestInterface): ResponseInterface $executor
     * @param (callable(ServerRequestInterface): string)|null                                      $localeResolver
     * @param (callable(ServerRequestInterface, Operation): array<string, list<FieldOption>>)|null $optionsResolver
     * @param list<string>                                                                         $stylesheets
     */
    public function __construct(
        private Operation $operation,
        callable $executor,
        private ResponseFactoryInterface $responseFactory,
        private OperationFormBinder $binder = new OperationFormBinder(),
        private FormHtmlRenderer $renderer = new FormHtmlRenderer(),
        ?callable $localeResolver = null,
        private string $submitLabel = 'Submit',
        private ?string $documentTitle = null,
        ?callable $optionsResolver = null,
        private ?string $iconHref = null,
        array $stylesheets = [],
    ) {
        FormDocument::validateIconHref($iconHref);
        $this->stylesheets = FormDocument::validateStylesheets($stylesheets);
        $this->executor = \Closure::fromCallable($executor);
        $this->localeResolver = $localeResolver === null ? null : \Closure::fromCallable($localeResolver);
        $this->optionsResolver = $optionsResolver === null ? null : \Closure::fromCallable($optionsResolver);
    }

    /**
     * Handles `GET` form rendering and `POST` validated submission for the configured {@see Operation}.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $method = strtoupper($request->getMethod());
        $locale = $this->resolveLocale($request);
        $action = $request->getUri()->getPath();

        if ($method === 'GET') {
            $csrf = $request->getAttribute(CsrfMiddleware::TOKEN_ATTRIBUTE);
            $form = $this->binder->initialView(
                $this->operation,
                csrfToken: \is_string($csrf) && trim($csrf) !== '' ? trim($csrf) : null,
                locale: $locale,
                fieldOptions: $this->resolveFieldOptions($request),
            );

            $markup = $this->renderer->render($form, $action, $this->submitLabel);

            return $this->html(200, $this->maybeWrapDocument($markup, $locale));
        }

        if ($method !== 'POST') {
            return $this->responseFactory->createResponse(405)->withHeader('Allow', 'GET, POST');
        }

        $bound = $this->binder->bindRequest(
            $this->operation,
            $request,
            $locale,
            $this->resolveFieldOptions($request),
        );
        if (!$bound->isValid()) {
            $markup = $this->renderer->render($bound, $action, $this->submitLabel);

            return $this->html(422, $this->maybeWrapDocument($markup, $locale));
        }

        return ($this->executor)($this->operation, $bound->values, $request);
    }

    /**
     * Resolves dynamic field options from the optional host callback, or an empty map when unset.
     *
     * @return array<string, list<FieldOption>>
     */
    private function resolveFieldOptions(ServerRequestInterface $request): array
    {
        if ($this->optionsResolver === null) {
            return [];
        }

        return ($this->optionsResolver)($request, $this->operation);
    }

    /**
     * Resolves active locale from custom resolver, `Accept-Language` header, or `'en'` default.
     */
    private function resolveLocale(ServerRequestInterface $request): string
    {
        if ($this->localeResolver !== null) {
            $resolved = trim(($this->localeResolver)($request));
            if ($resolved !== '') {
                return $resolved;
            }
        }

        $header = trim($request->getHeaderLine('Accept-Language'));
        if ($header === '') {
            return 'en';
        }
        $first = trim(explode(',', $header, 2)[0]);
        $tag = trim(explode(';', $first, 2)[0]);

        return $tag !== '' ? $tag : 'en';
    }

    private function maybeWrapDocument(string $markup, string $locale): string
    {
        if ($this->documentTitle === null) {
            return $markup;
        }

        return FormDocument::wrap(
            $this->documentTitle,
            $markup,
            $locale,
            iconHref: $this->iconHref,
            stylesheets: $this->stylesheets,
        );
    }

    /**
     * Creates an HTML PSR-7 response with `Content-Type: text/html; charset=utf-8`.
     */
    private function html(int $status, string $markup): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8');
        $response->getBody()->write($markup);

        return $response;
    }
}
