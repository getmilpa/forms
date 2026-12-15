---
name: forms
description: Bind, validate, localize errors, and render CSRF-protected HTML forms directly from Operation schemas using milpa/forms.
---

# Using `milpa/forms`

`milpa/forms` composes `milpa/live` (`SchemaFormParser`, `FormBinder`, `FormView`), `milpa/command` (`Operation`), and `milpa/web-security` (`CsrfMiddleware`, `PathMatcher`) to serve validated web forms without adding cookies or session state to stateless routes.

## Core Pattern

1. Scope `CsrfMiddleware` strictly to form prefixes via `Milpa\WebSecurity\PathMatcher`.
2. Wire an explicit `Milpa\Forms\OperationFormHandler($operation, $executor, $responseFactory)` on the opted-in route.
3. Let `$executor` invoke your governed `OperationRunner` with the typed `$values` returned after validation passes.
4. Customize error localization by passing a `Milpa\Forms\LocaleErrorTranslator($customCatalogs)` to `OperationFormBinder`.

## Invariants

- Never auto-expose operations as web forms; mount `OperationFormHandler` explicitly on opted-in routes.
- Invalid submissions return `422` with XSS-escaped submitted values and localized `<p role="alert">` error messages, and never invoke `$executor`.
- Stateless endpoints excluded by `PathMatcher` receive zero cookies, zero CSRF state, and zero session overhead.
