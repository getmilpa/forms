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

Those are the pieces. On a plugin route, `FormMiddlewareStack` puts the session, the hardened cookie and the CSRF check
around the form, on that route and nowhere else, without touching `config/http.php`:

```php
use Milpa\Forms\FormMiddlewareStack;
use Milpa\Forms\LocaleErrorTranslator;
use Milpa\Forms\OperationFormBinder;
use Milpa\Forms\OperationFormHandler;

// boot(): the form, in the container.
$this->container->registerService(OperationFormHandler::class, new OperationFormHandler(
    operation: $operation,
    executor: static fn ($op, array $values, $request) => $runGovernedOperation($op, $values, $request),
    responseFactory: $psr17,
    binder: new OperationFormBinder(translator: new LocaleErrorTranslator([
        'en' => ['required' => 'Fill in {label}.'],
        'es' => ['required' => 'Llena {label}.'],
    ])),
    documentTitle: 'Book a unit',
));

// routes(): the path of the route and the path of the stack are the same one.
new Route(
    '/rentals/book',
    [HttpMethod::GET, HttpMethod::POST],
    'rentals.book',
    FormMiddlewareStack::forPath('/rentals/book', $root . '/var/rentals-csrf.json', $psr17),
    new HandlerReference(OperationFormHandler::class, 'handle'),
);
```

- Pass the path as the route declares it: `/units/{unit}/book` and a last slash are both fine. A parameter stands for any
  one segment, so the stack covers `/units/7/book` and leaves `/units` and `/units/health` without cookies.
- A route names its handler by class, so the container holds one `OperationFormHandler`. An app with two forms gives each
  one a small class of its own that holds its `OperationFormHandler` and calls `handle()`.
- A message catalog may be written by locale, as above, or by error code: `['required' => ['en' => '…', 'es' => '…']]`.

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
| `Milpa\Forms\FormDocument` | Wraps the form in a complete, escaped HTML5 document with its title and language |
| `Milpa\Forms\FormMiddlewareStack` | The session, hardened cookie and CSRF middleware of one form, for the route that serves it |
| `Milpa\Forms\OperationFormHandler` | Opt-in PSR-15 handler (`GET` render, `POST` validate + governed executor, `422` errors, `405` guard) |

## License

Apache-2.0 — see [LICENSE](LICENSE).

Milpa is designed, built, and maintained by **[Rodrigo Vicente - TeamX Agency](https://teamx.agency/?utm_source=github&utm_medium=readme&utm_campaign=milpa&utm_content=forms)**.
