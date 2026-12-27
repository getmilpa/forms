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

use Milpa\Live\Schema\FieldType;
use Milpa\Live\Schema\FormField;

/**
 * Pure, XSS-escaped HTML5 renderer for {@see BoundOperationForm} instances.
 *
 * Renders hidden `_csrf` tokens only when present, preserves submitted values on validation failure,
 * and outputs localized `<p role="alert">` messages beside invalid fields.
 */
final readonly class FormHtmlRenderer
{
    public function __construct(private string $csrfFieldName = '_csrf')
    {
    }

    /**
     * Renders `$form` as a complete escaped HTML `<form>` element posting to `$action`.
     */
    public function render(BoundOperationForm $form, string $action, string $submitLabel = 'Submit'): string
    {
        $parts = [
            \sprintf(
                '<form method="post" action="%s" data-operation="%s" novalidate>',
                self::esc($action),
                self::esc($form->operationName),
            ),
        ];

        if ($form->csrfToken !== null) {
            $parts[] = \sprintf(
                '<input type="hidden" name="%s" value="%s">',
                self::esc($this->csrfFieldName),
                self::esc($form->csrfToken),
            );
        }

        foreach ($form->view->definition->fields as $field) {
            $value = $form->view->values[$field->name] ?? null;
            $errors = $form->localizedErrors[$field->name] ?? [];
            $parts[] = $this->renderField($form, $field, $value, $errors);
        }

        $parts[] = \sprintf('<button type="submit">%s</button>', self::esc($submitLabel));
        $parts[] = '</form>';

        return implode("\n", $parts);
    }

    /**
     * Renders one form field container with label, control, and localized errors.
     *
     * @param list<string> $errors
     */
    private function renderField(BoundOperationForm $form, FormField $field, mixed $value, array $errors): string
    {
        $id = 'field_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $field->name);
        $requiredAttr = $field->required ? ' required' : '';
        $invalidAttr = $errors !== [] ? ' aria-invalid="true"' : '';
        $lines = [
            '<div data-field="' . self::esc($field->name) . '">',
            \sprintf('<label for="%s">%s</label>', self::esc($id), self::esc($field->label)),
        ];

        if (\array_key_exists($field->name, $form->fieldOptions)) {
            $lines[] = \sprintf('<select id="%s" name="%s"%s%s>', self::esc($id), self::esc($field->name), $requiredAttr, $invalidAttr);
            foreach ($form->fieldOptions[$field->name] as $opt) {
                $selected = \is_scalar($value) && (string) $value === $opt->value ? ' selected' : '';
                $disabled = $opt->disabled === true ? ' disabled' : '';
                $lines[] = \sprintf(
                    '<option value="%s"%s%s>%s</option>',
                    self::esc($opt->value),
                    $selected,
                    $disabled,
                    self::esc($opt->label),
                );
            }
            $lines[] = '</select>';
        } elseif ($field->constraints->enumOptions !== null) {
            $lines[] = \sprintf('<select id="%s" name="%s"%s%s>', self::esc($id), self::esc($field->name), $requiredAttr, $invalidAttr);
            foreach ($field->constraints->enumOptions as $option) {
                $optStr = (string) $option;
                $selected = $value === $option ? ' selected' : '';
                $lines[] = \sprintf('<option value="%s"%s>%s</option>', self::esc($optStr), $selected, self::esc($optStr));
            }
            $lines[] = '</select>';
        } elseif ($field->type === FieldType::Boolean) {
            $checked = $value === true ? ' checked' : '';
            $lines[] = \sprintf('<input type="checkbox" id="%s" name="%s" value="1"%s%s>', self::esc($id), self::esc($field->name), $checked, $invalidAttr);
        } elseif ($field->type === FieldType::Text && $field->constraints->maxLength !== null && $field->constraints->maxLength > 200) {
            $valStr = \is_scalar($value) ? (string) $value : '';
            $constraintAttrs = $this->constraintAttributes($field);
            $lines[] = \sprintf(
                '<textarea id="%s" name="%s"%s%s%s>%s</textarea>',
                self::esc($id),
                self::esc($field->name),
                $requiredAttr,
                $invalidAttr,
                $constraintAttrs,
                self::esc($valStr),
            );
        } else {
            $inputType = $this->inputTypeFor($field);
            $valStr = \is_scalar($value) ? (string) $value : '';
            $constraintAttrs = $this->constraintAttributes($field);
            $autocomplete = $this->autocompleteFor($field);
            $autocompleteAttr = $autocomplete !== null ? ' autocomplete="' . $autocomplete . '"' : '';
            $lines[] = \sprintf(
                '<input type="%s" id="%s" name="%s" value="%s"%s%s%s%s>',
                $inputType,
                self::esc($id),
                self::esc($field->name),
                self::esc($valStr),
                $requiredAttr,
                $invalidAttr,
                $constraintAttrs,
                $autocompleteAttr,
            );
        }

        foreach ($errors as $message) {
            $lines[] = \sprintf('<p role="alert">%s</p>', self::esc($message));
        }

        $lines[] = '</div>';

        return implode("\n", $lines);
    }

    private function inputTypeFor(FormField $field): string
    {
        if ($field->type === FieldType::Integer || $field->type === FieldType::Number) {
            return 'number';
        }

        return match ($field->constraints->format) {
            'email' => 'email',
            'date' => 'date',
            'uri' => 'url',
            default => 'text',
        };
    }

    private function autocompleteFor(FormField $field): ?string
    {
        if ($field->type !== FieldType::Text) {
            return null;
        }
        if ($field->constraints->format === 'email') {
            return 'email';
        }
        if ($field->constraints->format === 'uri') {
            return 'url';
        }

        return match (strtolower($field->name)) {
            'name', 'full_name', 'fullname' => 'name',
            'first_name', 'given_name' => 'given-name',
            'last_name', 'family_name' => 'family-name',
            'email' => 'email',
            'phone', 'tel', 'telephone' => 'tel',
            'organization', 'company' => 'organization',
            'website', 'url' => 'url',
            'username' => 'username',
            'address', 'street_address' => 'street-address',
            'postal_code', 'zip', 'zip_code' => 'postal-code',
            'country' => 'country-name',
            default => null,
        };
    }

    private function constraintAttributes(FormField $field): string
    {
        $attrs = '';
        $c = $field->constraints;
        if ($c->minLength !== null) {
            $attrs .= ' minlength="' . $c->minLength . '"';
        }
        if ($c->maxLength !== null) {
            $attrs .= ' maxlength="' . $c->maxLength . '"';
        }
        if ($c->min !== null) {
            $attrs .= ' min="' . self::esc((string) $c->min) . '"';
        }
        if ($c->max !== null) {
            $attrs .= ' max="' . self::esc((string) $c->max) . '"';
        }
        if ($field->type === FieldType::Number) {
            $attrs .= ' step="any"';
        }
        if ($c->pattern !== null && $field->type === FieldType::Text && ($c->maxLength === null || $c->maxLength <= 200)) {
            $attrs .= ' pattern="' . self::esc($c->pattern->raw) . '"';
        }

        return $attrs;
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
