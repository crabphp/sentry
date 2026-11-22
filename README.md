# crabphp/sentry

Error reporting for the [Crab framework](https://github.com/crabphp/framework): the errors your application logs, sent to [Sentry](https://sentry.io) or a Sentry-compatible tracker such as [Crab Trap](https://github.com/crabphp/trap) or Harbor. No SDK: one HTTP request per error, over the framework's own client.

- **Nothing changes in your log.** Every record is still written where it was; errors (and above) are reported as well.
- **Never in the way.** Inside a worker (a request, a queue job, a scheduled task) the report is sent in its own task, so nothing waits on the tracker. A tracker that is down or slow is dropped silently, never your failure.
- **No secrets.** A context key that names a secret (`password`, `token`, `key`, `secret`, `auth`, `cookie`, `credential`) is neither sent nor filled into the message; stack frames carry no arguments.
- **Wired everywhere, off until set.** Without a DSN nothing is reported.

## Install

```sh
composer require crabphp/sentry
```

```php
// app.php
->withPlugins([\Crab\Sentry\SentryPlugin::class])
```

```php
// config/sentry.php
return [
    'dsn' => env('SENTRY_DSN'),          // https://{key}@{host}/{project}; empty reports nothing
    // 'environment' => 'production',    // default: development with app.debug on, else production
    // 'server_name' => 'app.example.com', // default: the host of app.url
    // 'release' => '1.4.0',
    // 'threshold' => 'error',           // the lowest level reported
    // 'timeout' => 3,                   // seconds a send may take
];
```

Then wrap your logger so its errors are reported, in your application's setup:

```php
use Crab\Contracts\Log\Logger;
use Crab\Contracts\Sentry\Reporter;
use Crab\Sentry\ReportingLogger;
use Crab\Sentry\SentryPlugin;

$container->singleton(Logger::class, fn($container) => new ReportingLogger(
    new \Crab\Log\Logger($app->path(config('log.path')), config('log.level'), $container->get(\Crab\Contracts\Clock\Clock::class)),
    $container->get(Reporter::class),
    SentryPlugin::threshold($container),
));
$container->singleton(\Psr\Log\LoggerInterface::class, Logger::class);
```

The framework's container cannot wrap a binding a plugin did not make, and a package may not build the framework's logger, so this one step is yours (see [docs/framework-feedback.md](docs/framework-feedback.md)).

## Report by hand

```php
public function __construct(private \Crab\Contracts\Sentry\Reporter $reporter) {}

$this->reporter->report('error', 'Payment {id} failed', ['id' => $id, 'exception' => $error]);
```

`context['exception']` is sent with its chain and stack; `context['method']` and `context['path']` become the request; other scalar values go as extra data.

## Testing

Set `'reporter' => 'array'` in your tests' configuration, then assert on what would have been sent:

```php
$reports = $app->container->get(\Crab\Sentry\ArrayReporter::class)->reports();
```

## Send to Crab Trap or Harbor

Create a project there and use its DSN. Events go to `/api/{project}/store/` with `X-Sentry-Auth`, as Sentry's own SDKs send them.
