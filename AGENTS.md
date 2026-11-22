# Agents

The framework's [AGENTS.md](https://github.com/crabphp/framework/blob/main/AGENTS.md) holds for this package: its rules for code, comments, tests and documentation all apply. What follows is particular to sentry.

## Sentry

- Reporting never throws and never makes its caller wait: inside a fiber the send is a `Task`; outside one it is sent inline. A failure to send is dropped, never logged (logging an error would report again).
- `Event` is the one place an event is written. A context key naming a secret is never sent nor interpolated; frames never carry arguments. Tests assert both.
- `ReportingLogger` writes every record to the logger it wraps first, then reports from its threshold, and never reports while reporting.
- No SDK and no runtime dependency beyond the framework.
