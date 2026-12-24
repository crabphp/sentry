# Changelog

## 0.1.1 — 2026-12-25

- **An error that quotes bytes that are not UTF-8 is reported:** such bytes, as a database error may hold, are sent as `?`, and a number that is not finite as text. JSON holds neither, and the whole report was dropped without a word.

## 0.1.0

- `Contracts\Sentry\Reporter`, with `HttpReporter` (Sentry's store endpoint over the framework's HTTP client, in its own task inside a worker), `NullReporter` and `ArrayReporter`.
- `Dsn`, `Event` (levels, exception chains with stacks, request, extra data, secrets left out) and `ReportingLogger` (errors and above reported, everything still logged).
- `SentryPlugin`: the `sentry` settings section (dsn, reporter, environment, server_name, release, threshold, timeout).
- Extracted from Crabsmith's own reporter (crabphp/crabsmith, 2026-11-23).
