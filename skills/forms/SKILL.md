---
name: forms
description: Bind, validate, localize errors, and render CSRF-protected HTML forms directly from Operation schemas using milpa/forms.
---

# Using `milpa/forms`

`milpa/forms` composes `milpa/live` (`SchemaFormParser`, `FormBinder`, `FormView`), `milpa/command` (`Operation`), and `milpa/web-security` (`CsrfMiddleware`, `PathMatcher`) to serve validated web forms without adding cookies or session state to stateless routes.

## Core Pattern

1. Put `Milpa\Forms\FormMiddlewareStack::forPath('/<path>', $csrfStorePath, $responseFactory)` on the form's route, with the path that route declares (`{parameters}` included). It scopes the session, the hardened cookie and `CsrfMiddleware` to that form.
2. Wire an explicit `Milpa\Forms\OperationFormHandler($operation, $executor, $responseFactory)` on the opted-in route.
3. Let `$executor` invoke your governed `OperationRunner` with the typed `$values` returned after validation passes.
4. Customize error localization with `new OperationFormBinder(translator: new LocaleErrorTranslator(['es' => ['required' => 'Llena {label}.']]))`, by locale or by error code.
5. A route names its handler by class: an app with two forms wraps each `OperationFormHandler` in a class of its own.

## Invariants

- Never auto-expose operations as web forms; mount `OperationFormHandler` explicitly on opted-in routes.
- Invalid submissions return `422` with XSS-escaped submitted values and localized `<p role="alert">` error messages, and never invoke `$executor`.
- Stateless endpoints excluded by `PathMatcher` receive zero cookies, zero CSRF state, and zero session overhead.
