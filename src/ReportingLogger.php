<?php

declare(strict_types=1);

namespace Crab\Sentry;

use Crab\Contracts\Log\Logger;
use Crab\Contracts\Sentry\Reporter;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * The application's logger, with its errors reported as well: every record goes to the logger it wraps, as before,
 * and one at the threshold or above (error by default: a 5xx, a failed job, a worker's failure) is also reported. A
 * report made while reporting is not made again.
 *
 *     $container->singleton(Logger::class, fn($c) => new ReportingLogger(new \Crab\Log\Logger(...), $c->get(Reporter::class)));
 */
final class ReportingLogger extends AbstractLogger implements Logger
{
    private const array ORDER = [
        LogLevel::DEBUG => 0,
        LogLevel::INFO => 1,
        LogLevel::NOTICE => 2,
        LogLevel::WARNING => 3,
        LogLevel::ERROR => 4,
        LogLevel::CRITICAL => 5,
        LogLevel::ALERT => 6,
        LogLevel::EMERGENCY => 7,
    ];

    private bool $reporting = false;

    public function __construct(
        private readonly Logger $inner,
        private readonly Reporter $reporter,
        private readonly string $threshold = LogLevel::ERROR,
    ) {
        if (!isset(self::ORDER[$threshold])) {
            throw new \InvalidArgumentException("{$threshold} is not a PSR-3 level.");
        }
    }

    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $this->inner->log($level, $message, $context);
        $name = is_string($level) ? strtolower($level) : '';
        if ($this->reporting || (self::ORDER[$name] ?? -1) < self::ORDER[$this->threshold]) {
            return;
        }
        $this->reporting = true;
        try {
            $this->reporter->report($name, (string) $message, $context);
        } catch (\Throwable) {
            // A reporter never throws; one that does is not allowed to break the logging that called it.
        } finally {
            $this->reporting = false;
        }
    }
}
