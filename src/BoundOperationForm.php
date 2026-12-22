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

use Milpa\Live\Schema\FormView;

/**
 * Immutable result of binding an HTTP request (or initial render state) against a `milpa/command` {@see \Milpa\Command\Operation}.
 */
final readonly class BoundOperationForm
{
    /**
     * @param array<string, mixed>             $values          coerced input values ready for governed Operation execution when valid
     * @param array<string, list<string>>      $localizedErrors map of field name to localized error messages
     * @param array<string, list<FieldOption>> $fieldOptions    optional dynamic `(value, label, disabled)` options keyed by field name
     */
    public function __construct(
        public string $operationName,
        public FormView $view,
        public array $values,
        public array $localizedErrors,
        public ?string $csrfToken = null,
        public string $locale = 'en',
        public array $fieldOptions = [],
    ) {
    }

    /**
     * True when every field satisfied its `Operation` input schema with zero validation errors.
     */
    public function isValid(): bool
    {
        return $this->localizedErrors === [];
    }
}
