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

use Milpa\Live\Schema\FieldError;

/**
 * Translates machine-stable {@see FieldError} codes from `milpa/live` into localized human messages.
 */
interface ErrorTranslatorInterface
{
    /**
     * Renders a localized validation error message for `$fieldLabel` and `$error` in `$locale`.
     */
    public function translate(string $fieldLabel, FieldError $error, string $locale = 'en'): string;
}
