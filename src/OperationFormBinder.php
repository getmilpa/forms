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
use Milpa\Live\Schema\FormBinder;
use Milpa\Live\Schema\FormDefinition;
use Milpa\Live\Schema\FormView;
use Milpa\Live\Schema\SchemaFormParser;
use Milpa\Live\Schema\ValidationResult;
use Milpa\WebSecurity\CsrfMiddleware;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Binds PSR-7 web requests directly against a `milpa/command` {@see Operation}'s JSON Schema
 * using `milpa/live`'s {@see SchemaFormParser} and {@see FormBinder}, translating errors into
 * the requested locale and carrying any CSRF token exposed by `milpa/web-security`.
 */
final readonly class OperationFormBinder
{
    public function __construct(
        private SchemaFormParser $parser = new SchemaFormParser(),
        private FormBinder $binder = new FormBinder(),
        private ErrorTranslatorInterface $translator = new LocaleErrorTranslator(),
    ) {
    }

    /**
     * Parses `$operation->inputSchema` into a `milpa/live` {@see FormDefinition}.
     */
    public function definitionFor(Operation $operation): FormDefinition
    {
        return $this->parser->fromSchema(
            $operation->name,
            $operation->inputSchema ?? ['type' => 'object', 'properties' => []],
        );
    }

    /**
     * Builds an initial (unvalidated) {@see BoundOperationForm} suitable for rendering a `GET` form.
     *
     * @param array<string, mixed> $prefill
     */
    public function initialView(
        Operation $operation,
        array $prefill = [],
        ?string $csrfToken = null,
        string $locale = 'en',
    ): BoundOperationForm {
        $definition = $this->definitionFor($operation);
        $values = [];
        foreach ($definition->fields as $field) {
            $values[$field->name] = \array_key_exists($field->name, $prefill) ? $prefill[$field->name] : $field->default;
        }

        $view = new FormView($definition, $values, new ValidationResult(true, []));

        return new BoundOperationForm(
            operationName: $operation->name,
            view: $view,
            values: $values,
            localizedErrors: [],
            csrfToken: $csrfToken,
            locale: $locale,
        );
    }

    /**
     * Extracts raw form or JSON payload from `$request`, binds and validates against `$operation`,
     * and returns a {@see BoundOperationForm} with localized validation messages.
     */
    public function bindRequest(Operation $operation, ServerRequestInterface $request, string $locale = 'en'): BoundOperationForm
    {
        $definition = $this->definitionFor($operation);
        $raw = $this->extractPayload($request);
        $submission = $this->binder->bind($definition, $raw);

        $labels = [];
        foreach ($definition->fields as $field) {
            $labels[$field->name] = $field->label;
        }

        $localized = [];
        foreach ($submission->validation->errors as $fieldName => $fieldErrors) {
            $label = $labels[$fieldName] ?? $fieldName;
            $messages = [];
            foreach ($fieldErrors as $error) {
                $messages[] = $this->translator->translate($label, $error, $locale);
            }
            $localized[$fieldName] = $messages;
        }

        $csrf = $request->getAttribute(CsrfMiddleware::TOKEN_ATTRIBUTE);
        $csrfToken = \is_string($csrf) && trim($csrf) !== '' ? trim($csrf) : null;

        return new BoundOperationForm(
            operationName: $operation->name,
            view: new FormView($definition, $submission->values, $submission->validation),
            values: $submission->values,
            localizedErrors: $localized,
            csrfToken: $csrfToken,
            locale: $locale,
        );
    }

    /**
     * Reads form-encoded parsed body or falls back to decoding a JSON object request body.
     *
     * @return array<string, mixed>
     */
    private function extractPayload(ServerRequestInterface $request): array
    {
        $parsed = $request->getParsedBody();
        if (\is_array($parsed)) {
            $out = [];
            foreach ($parsed as $key => $val) {
                if (\is_string($key)) {
                    $out[$key] = $val;
                }
            }

            return $out;
        }

        $contentType = strtolower($request->getHeaderLine('Content-Type'));
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode((string) $request->getBody(), true);
            if (\is_array($decoded)) {
                $out = [];
                foreach ($decoded as $key => $val) {
                    if (\is_string($key)) {
                        $out[$key] = $val;
                    }
                }

                return $out;
            }
        }

        return [];
    }
}
