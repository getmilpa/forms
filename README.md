<p align="center">
  <a href="https://github.com/getmilpa">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-dark.svg">
      <img src="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-light.svg" alt="Milpa" width="300">
    </picture>
  </a>
</p>

# Milpa Forms

> Opt-in **web form binding, XSS-escaped HTML rendering, CSRF integration, and localized validation** composing `milpa/live` schemas, `milpa/command` `Operation` contracts, and `milpa/web-security` — zero sessions or cookies on stateless routes, PHPStan Level 8 clean.

[![CI](https://github.com/getmilpa/forms/actions/workflows/ci.yml/badge.svg)](https://github.com/getmilpa/forms/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/milpa/forms.svg)](https://packagist.org/packages/milpa/forms)
[![PHP](https://img.shields.io/badge/php-%E2%89%A5%208.3-777bb4.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue.svg)](LICENSE)
[![Docs](https://img.shields.io/badge/docs-API%20reference-blue.svg)](https://getmilpa.github.io/forms/)

## Install

```bash
composer require milpa/forms
```

Or via Milpa's governed capability path:

```bash
php bin/coa capabilities:enable forms --sign
```

## Quick Start

```php
use Milpa\Forms\OperationFormHandler;
use Milpa\WebSecurity\CsrfMiddleware;
use Milpa\WebSecurity\InMemoryCsrfTokenStore;
use Milpa\WebSecurity\PathMatcher;

$formRoutes = new PathMatcher(onlyPrefixes: ['/<form-prefix>'], excludePaths: ['/<stateless-path>']);
$csrf = new CsrfMiddleware(new InMemoryCsrfTokenStore(), $responseFactory, matcher: $formRoutes);

$handler = new OperationFormHandler(
    operation: $operation,
    executor: static fn ($op, array $values, $request) => $runGovernedOperation($op, $values, $request),
    responseFactory: $responseFactory,
);
```

- `GET` renders an escaped HTML5 form with `<input type="hidden" name="_csrf">` when an active CSRF token is present.
- `POST` coerces and validates against `$operation->inputSchema` via `milpa/live`, returning `422` with localized errors (`en`, `es`, or custom catalogs) on failure or forwarding typed values to your governed executor on success.
- Stateless routes excluded from `PathMatcher` remain untouched with zero cookies or session state.

## Public API

| Class or Interface | Role |
| --- | --- |
| `Milpa\Forms\OperationFormBinder` | Binds PSR-7 form or JSON requests against `Operation::$inputSchema` via `milpa/live` |
| `Milpa\Forms\BoundOperationForm` | Immutable `FormView`, coerced values, localized errors, optional CSRF token, and dynamic field options |
| `Milpa\Forms\FieldOption` | Immutable `(value, label, disabled)` option for repository- or tenant-backed `<select>` fields |
| `Milpa\Forms\ErrorTranslatorInterface` | Contract translating `milpa/live` `FieldError` codes into localized messages |
| `Milpa\Forms\LocaleErrorTranslator` | Built-in `en` and `es` message catalogs with custom locale override support |
| `Milpa\Forms\FormHtmlRenderer` | Pure XSS-escaped HTML5 form renderer (`input`, `select`, `checkbox`, `_csrf`, alerts) |
| `Milpa\Forms\OperationFormHandler` | Opt-in PSR-15 handler (`GET` render, `POST` validate + governed executor, `422` errors, `405` guard) |

## License

Apache-2.0 — see [LICENSE](LICENSE).

Milpa is designed, built, and maintained by **[Rodrigo Vicente - TeamX Agency](https://teamx.agency/?utm_source=github&utm_medium=readme&utm_campaign=milpa&utm_content=forms)**.
