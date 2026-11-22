<?php

declare(strict_types=1);

namespace Crab\Sentry;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Config\Config;
use Crab\Contracts\Container\Container;
use Crab\Contracts\HttpClient\Client;
use Crab\Contracts\Plugin;
use Crab\Contracts\Sentry\Reporter;

/**
 * Binds Contracts\Sentry\Reporter from the "sentry" configuration section:
 *
 *     dsn          the project's DSN, https://{key}@{host}/{project}; null reports nothing (NullReporter)
 *     reporter     null (from the DSN) or "array" (ArrayReporter, for an application's tests)
 *     environment  sent with each event; null is "development" with app.debug on, else "production"
 *     server_name  sent with each event; null is the host of app.url
 *     release      sent with each event when set
 *     threshold    the lowest level ReportingLogger reports; "error"
 *     timeout      seconds a send may take; 3
 *
 * Errors are reported by wrapping the application's logger in ReportingLogger, which an application does in its own
 * setup: a package may not build the framework's logger, and the container cannot decorate a binding (see
 * docs/framework-feedback.md).
 */
final class SentryPlugin implements Plugin
{
    private const array LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public function register(Container $container): void
    {
        $text = ['type' => ['string', 'null']];
        $container->get(Config::class)->defaults(
            'sentry',
            [
                'dsn' => null,
                'reporter' => null,
                'environment' => null,
                'server_name' => null,
                'release' => null,
                'threshold' => 'error',
                'timeout' => 3,
            ],
            [
                'dsn' => $text,
                'reporter' => ['enum' => [null, 'array']],
                'environment' => $text,
                'server_name' => $text,
                'release' => $text,
                'threshold' => ['enum' => self::LEVELS],
                'timeout' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 30],
            ],
        );
        $container->singleton(ArrayReporter::class, static fn(): ArrayReporter => new ArrayReporter());
        $container->singleton(Reporter::class, static function (Container $container): Reporter {
            $config = $container->get(Config::class);
            $config->check('sentry');
            if ($config->get('sentry.reporter') === 'array') {
                return $container->get(ArrayReporter::class);
            }
            $dsn = trim((string) $config->get('sentry.dsn'));
            if ($dsn === '') {
                return new NullReporter();
            }
            $parsed = Dsn::parse($dsn) ?? throw new \InvalidArgumentException(
                'sentry.dsn is not a DSN; it takes https://{key}@{host}/{project}.',
            );
            $host = parse_url((string) $config->get('app.url'), PHP_URL_HOST);
            return new HttpReporter(
                $container->get(Client::class),
                $container->get(Clock::class),
                $parsed,
                (string) (
                    $config->get('sentry.environment')
                    ?? (filter_var($config->get('app.debug'), FILTER_VALIDATE_BOOL) ? 'development' : 'production')
                ),
                (string) ($config->get('sentry.server_name') ?? (is_string($host) ? $host : '')),
                (string) $config->get('sentry.release'),
                (float) $config->get('sentry.timeout'),
            );
        });
    }

    /** The lowest level a ReportingLogger made from this configuration reports. */
    public static function threshold(Container $container): string
    {
        return (string) $container->get(Config::class)->get('sentry.threshold');
    }
}
