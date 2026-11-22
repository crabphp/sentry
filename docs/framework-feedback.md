# Framework feedback

## A plugin cannot wrap a binding it did not make

A reporter that sees the application's errors must sit around its logger: `ReportingLogger(inner, reporter)`. The container has `bind`, `singleton` and `instance`, but no way to decorate an existing binding, and a package may not build the framework's `Crab\Log\Logger` (packages depend on contracts only). So `SentryPlugin` binds the reporter, and the application wraps its own logger in its setup.

```php
// Wanted, in a plugin's register():
$container->extend(Logger::class, fn(Logger $inner, Container $c) => new ReportingLogger($inner, $c->get(Reporter::class)));
```

Wanted: `Container::extend()` (Laravel's name), running the wrapper on the binding's first make, for the binding and its aliases alike.
