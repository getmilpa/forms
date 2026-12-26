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
 * Built-in localized {@see ErrorTranslatorInterface} shipping English (`en`) and Spanish (`es`)
 * translations for all ten closed {@see FieldError} codes of `milpa/live`, with optional custom overrides.
 */
final readonly class LocaleErrorTranslator implements ErrorTranslatorInterface
{
    /** @var array<string, array<string, string>> */
    private const DEFAULT_CATALOGS = [
        'en' => [
            'required' => '{label} is required.',
            'invalid_integer' => '{label} must be a whole number.',
            'invalid_number' => '{label} must be a valid number.',
            'invalid_boolean' => '{label} must be true or false.',
            'below_minimum' => '{label} is below the allowed minimum.',
            'above_maximum' => '{label} exceeds the allowed maximum.',
            'too_short' => '{label} is too short.',
            'too_long' => '{label} is too long.',
            'pattern_mismatch' => '{label} does not match the required format.',
            'not_in_enum' => '{label} must be one of the allowed options.',
            'invalid_email' => '{label} must be a valid email address.',
            'invalid_date' => '{label} must be a valid date (YYYY-MM-DD).',
            'invalid_date_time' => '{label} must be a valid date and time.',
            'invalid_uuid' => '{label} must be a valid UUID.',
            'invalid_uri' => '{label} must be a valid URI.',
            'invalid_format' => '{label} has an invalid format.',
        ],
        'es' => [
            'required' => '{label} es obligatorio.',
            'invalid_integer' => '{label} debe ser un número entero.',
            'invalid_number' => '{label} debe ser un número válido.',
            'invalid_boolean' => '{label} debe ser verdadero o falso.',
            'below_minimum' => '{label} está por debajo del mínimo permitido.',
            'above_maximum' => '{label} supera el máximo permitido.',
            'too_short' => '{label} es demasiado corto.',
            'too_long' => '{label} es demasiado largo.',
            'pattern_mismatch' => '{label} no cumple con el formato requerido.',
            'not_in_enum' => '{label} debe ser una de las opciones permitidas.',
            'invalid_email' => '{label} debe ser un correo electrónico válido.',
            'invalid_date' => '{label} debe ser una fecha válida (AAAA-MM-DD).',
            'invalid_date_time' => '{label} debe ser una fecha y hora válida.',
            'invalid_uuid' => '{label} debe ser un UUID válido.',
            'invalid_uri' => '{label} debe ser una URI válida.',
            'invalid_format' => '{label} tiene un formato no válido.',
        ],
    ];

    /** @var array<string, array<string, string>> */
    private array $catalogs;

    /**
     * Merge the messages of a house over the built-in ones.
     *
     * A catalog may be written by locale, `['es' => ['required' => '…']]`, or by error code, `['required' => ['es' => '…']]`.
     * Both have the same type, and the second one used to be dropped without a word. No error code is a locale, so which
     * one was written is never a guess. A code this package does not know is only read by locale.
     *
     * @param array<string, array<string, string>> $customCatalogs additional or overriding templates, by locale or by error code
     */
    public function __construct(array $customCatalogs = [])
    {
        $merged = self::DEFAULT_CATALOGS;
        foreach ($customCatalogs as $locale => $entries) {
            if (isset(self::DEFAULT_CATALOGS['en'][$locale])) {
                foreach ($entries as $inLocale => $template) {
                    $merged[self::normalizeLocale($inLocale)][$locale] = $template;
                }

                continue;
            }
            $normalized = self::normalizeLocale($locale);
            $merged[$normalized] = array_merge($merged[$normalized] ?? [], $entries);
        }
        $this->catalogs = $merged;
    }

    /**
     * {@inheritDoc}
     */
    public function translate(string $fieldLabel, FieldError $error, string $locale = 'en'): string
    {
        $normalized = self::normalizeLocale($locale);
        $base = str_contains($normalized, '-') ? substr($normalized, 0, (int) strpos($normalized, '-')) : $normalized;

        $template = $this->catalogs[$normalized][$error->code]
            ?? $this->catalogs[$base][$error->code]
            ?? null;

        if ($template === null) {
            return $error->message;
        }

        return str_replace('{label}', $fieldLabel, $template);
    }

    /**
     * Normalizes tags such as `es_MX` or `ES-mx` to lowercase hyphenated BCP-47 form.
     */
    private static function normalizeLocale(string $locale): string
    {
        return strtolower(str_replace('_', '-', trim($locale)));
    }
}
