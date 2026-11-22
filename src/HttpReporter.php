<?php

declare(strict_types=1);

namespace Crab\Sentry;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\HttpClient\Client;
use Crab\Contracts\Sentry\Reporter;
use Crab\Engine\Async\Task;
use Crab\Engine\EventLoop;

/**
 * Sends errors to a Sentry store endpoint over the framework's HTTP client: no SDK. Inside a worker (a request, a
 * queue job, a scheduled task) the send is its own task, so the caller never waits on the tracker; outside one (a
 * console command) it is sent before returning. A failure to send is dropped: reporting must never break what it
 * reports on, nor log, which would report again.
 */
final readonly class HttpReporter implements Reporter
{
    public const string CLIENT = 'crabphp-sentry/0.1';

    public function __construct(
        private Client $http,
        private Clock $clock,
        private Dsn $dsn,
        private string $environment = 'production',
        private string $serverName = '',
        private string $release = '',
        private float $timeout = 3.0,
    ) {}

    public function report(string $level, string $message, array $context = []): void
    {
        $payload = Event::payload(
            $level,
            $message,
            $context,
            $this->environment,
            $this->serverName,
            $this->clock->now()->getTimestamp(),
            $this->release,
        );
        $send = function () use ($payload): void {
            try {
                $this->http->timeout($this->timeout)->post(
                    $this->dsn->endpoint,
                    headers: [
                        'X-Sentry-Auth' =>
                            'Sentry sentry_version=7, sentry_key='
                                . $this->dsn->key
                                . ', sentry_client='
                                . self::CLIENT,
                    ],
                    json: $payload,
                );
            } catch (\Throwable) {
                // Dropped: see the class's comment.
            }
        };
        if (\Fiber::getCurrent() === null) {
            $send();
            return;
        }
        Task::spawn(EventLoop::current(), $send);
    }
}
