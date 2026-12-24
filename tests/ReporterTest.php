<?php

declare(strict_types=1);

namespace Crab\Sentry\Tests;

use Crab\Clock\SystemClock;
use Crab\Contracts\Sentry\Reporter;
use Crab\Engine\EventLoop;
use Crab\HttpClient\FakeClient;
use Crab\Log\Logger;
use Crab\Sentry\ArrayReporter;
use Crab\Sentry\Dsn;
use Crab\Sentry\HttpReporter;
use Crab\Sentry\ReportingLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class ReporterTest extends TestCase
{
    private const string URL = 'https://h.example.com/api/5/store/';

    public function testAReportIsPostedWithTheKey(): void
    {
        $http = new FakeClient(['POST ' . self::URL => FakeClient::response(200, ['id' => 'ok'])]);
        $this->reporter($http)->report(LogLevel::ERROR, 'Boom: {what}', [
            'what' => 'disk',
            'exception' => new \RuntimeException('x'),
        ]);
        $sent = $http->sent('POST ' . self::URL);
        self::assertCount(1, $sent);
        self::assertSame(
            'Sentry sentry_version=7, sentry_key=pubkey, sentry_client=' . HttpReporter::CLIENT,
            $sent[0]->getHeaderLine('X-Sentry-Auth'),
        );
        $body = json_decode((string) $sent[0]->getBody(), true);
        self::assertSame('Boom: disk', $body['message']['formatted']);
        self::assertSame(['staging', 'app.example.com'], [$body['environment'], $body['server_name']]);
        self::assertSame(\RuntimeException::class, $body['exception']['values'][0]['type']);
    }

    public function testAnErrorThatQuotesBytesJsonCannotHoldIsStillReported(): void
    {
        $http = new FakeClient(['POST ' . self::URL => FakeClient::response(200, [])]);
        $this->reporter($http)->report(LogLevel::ERROR, "Bad \xff bytes at {ratio}", [
            'exception' => new \RuntimeException("Duplicate entry '\x80\xfe' for key"),
            'ratio' => NAN,
            'name' => 'Zoë',
        ]);

        $sent = $http->sent('POST ' . self::URL);
        self::assertCount(1, $sent);
        $body = json_decode((string) $sent[0]->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Bad ? bytes at NAN', $body['message']['formatted']);
        self::assertSame("Duplicate entry '??' for key", $body['exception']['values'][0]['value']);
        self::assertSame(['ratio' => 'NAN', 'name' => 'Zoë'], $body['extra']);
    }

    public function testInsideAWorkerTheCallerDoesNotWaitForTheTracker(): void
    {
        $http = new FakeClient(['POST ' . self::URL => FakeClient::response(200, [])]);
        $reporter = $this->reporter($http);
        $loop = EventLoop::current();
        $sentWhenReturned = null;
        // A request, a job or a scheduled task runs in a fiber of the loop, as this callback does.
        $loop->defer(static function () use ($reporter, $http, &$sentWhenReturned): void {
            $reporter->report(LogLevel::ERROR, 'In a worker');
            $sentWhenReturned = count($http->sent('POST ' . self::URL));
        });
        $loop->run();
        self::assertSame(0, $sentWhenReturned);
        self::assertCount(1, $http->sent('POST ' . self::URL));
    }

    public function testATrackerThatFailsOrCannotBeReachedIsNeverTheCallersProblem(): void
    {
        foreach ([FakeClient::response(500, 'down'), new \RuntimeException('connection refused')] as $answer) {
            $http = new FakeClient(['POST ' . self::URL => $answer]);
            $this->reporter($http)->report(LogLevel::CRITICAL, 'still fine');
            self::assertCount(1, $http->sent('POST ' . self::URL));
        }
    }

    public function testTheLoggerWritesEverythingAndReportsFromItsThreshold(): void
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        $reporter = new ArrayReporter();
        $logger = new ReportingLogger(new Logger($stream, LogLevel::DEBUG, new SystemClock()), $reporter);
        $logger->info('Started');
        $logger->warning('Slow');
        $logger->error('Failed {id}', ['id' => 7]);
        $logger->critical('Down');
        rewind($stream);
        $written = (string) stream_get_contents($stream);
        foreach (['Started', 'Slow', 'Failed 7', 'Down'] as $line) {
            self::assertStringContainsString($line, $written);
        }
        self::assertSame(
            [
                ['error',    'Failed {id}'],
                ['critical', 'Down'],
            ],
            array_map(static fn(array $r): array => [$r['level'], $r['message']], $reporter->reports()),
        );

        $warnings = new ArrayReporter();
        new ReportingLogger(
            new Logger($stream, LogLevel::DEBUG, new SystemClock()),
            $warnings,
            LogLevel::WARNING,
        )->warning('Slow');
        self::assertCount(1, $warnings->reports());
    }

    public function testAReporterThatLogsOrThrowsDoesNotLoopNorBreakLogging(): void
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        $calls = 0;
        $logger = null;
        $reporter = new class($calls, $logger) implements Reporter {
            /** @param ?ReportingLogger $logger */
            public function __construct(
                private int &$calls,
                private mixed &$logger,
            ) {}

            public function report(string $level, string $message, array $context = []): void
            {
                $this->calls++;
                $this->logger?->error('Reporting failed');
                throw new \RuntimeException('reporter broke');
            }
        };
        $logger = new ReportingLogger(new Logger($stream, LogLevel::DEBUG, new SystemClock()), $reporter);
        $logger->error('First');
        self::assertSame(1, $calls);
        rewind($stream);
        self::assertStringContainsString('Reporting failed', (string) stream_get_contents($stream));
    }

    private function reporter(FakeClient $http): HttpReporter
    {
        $dsn = Dsn::parse('https://pubkey@h.example.com/5');
        self::assertNotNull($dsn);
        return new HttpReporter($http, new SystemClock(), $dsn, 'staging', 'app.example.com');
    }
}
