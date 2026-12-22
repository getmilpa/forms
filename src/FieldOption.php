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
 * Immutable `(value, label, disabled)` option for a dynamically populated HTML `<select>`.
 *
 * Hosts resolve these from repositories or tenant-scoped queries (for example academy or coach
 * pickers) and pass them through {@see BoundOperationForm::$fieldOptions}. The submitted `value`
 * is compared strictly during server-side allowlist validation; `label` is the visible text.
 */
final readonly class FieldOption
{
    /**
     * @param string $value    submitted option value compared with strict equality during allowlist validation
     * @param string $label    visible option text rendered inside the `<select>`
     * @param bool   $disabled when true, the option is rendered disabled and rejected if submitted
     */
    public function __construct(
        public string $value,
        public string $label,
        public bool $disabled = false,
    ) {
    }
}
