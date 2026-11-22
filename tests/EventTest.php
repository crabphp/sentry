<?php

declare(strict_types=1);

namespace Crab\Sentry\Tests;

use Crab\Sentry\Dsn;
use Crab\Sentry\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class EventTest extends TestCase
{
    public function testADsnGivesTheStoreEndpointAndTheKey(): void
    {
        $dsn = Dsn::parse('https://0pubkey123abc@sentry.example.com/5');
        self::assertNotNull($dsn);
        self::assertSame(['https://sentry.example.com/api/5/store/', '0pubkey123abc'], [$dsn->endpoint, $dsn->key]);
        $local = Dsn::parse(' http://abc@127.0.0.1:8080/12 ');
        self::assertSame('http://127.0.0.1:8080/api/12/store/', $local?->endpoint);
        foreach ([
            '',
            'not-a-dsn',
            'https://sentry.example.com/5',
            'https://key@sentry.example.com/not-numeric',
            'ftp://k@h/1',
        ] as $bad) {
            self::assertNull(Dsn::parse($bad), $bad);
        }
        // The key is a secret of sorts: a dump does not show it.
        self::assertStringNotContainsString('0pubkey123abc', print_r($dsn, true));
    }

    public function testAnEventCarriesTheChainTheRequestAndNoSecrets(): void
    {
        $outer = new \LogicException('Request failed', 0, new \RuntimeException('DB gone'));
        $payload = Event::payload(
            LogLevel::ERROR,
            '{method} {path} failed: {message} {api_token}',
            [
                'method' => 'POST',
                'path' => '/api/v1/servers',
                'message' => 'Request failed',
                'request_id' => 'req-123',
                'api_token' => 'super-secret',
                'password' => 'hunter2',
                'exception' => $outer,
            ],
            'production',
            'app.example.com',
            1_700_000_000,
            '1.2.3',
        );
        self::assertSame('php', $payload['platform']);
        self::assertSame('error', $payload['level']);
        self::assertSame(['production', 'app.example.com', '1.2.3'], [
            $payload['environment'],
            $payload['server_name'],
            $payload['release'],
        ]);
        self::assertSame(1_700_000_000, $payload['timestamp']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $payload['event_id']);
        // A secret's placeholder stays as it was: its value is never filled in.
        self::assertSame('POST /api/v1/servers failed: Request failed {api_token}', $payload['message']['formatted']);
        self::assertSame(['method' => 'POST', 'url' => '/api/v1/servers'], $payload['request']);
        self::assertSame('req-123', $payload['extra']['request_id']);
        foreach (['api_token', 'password', 'exception'] as $gone) {
            self::assertArrayNotHasKey($gone, $payload['extra']);
        }
        self::assertStringNotContainsString('super-secret', (string) json_encode($payload));
        self::assertStringNotContainsString('hunter2', (string) json_encode($payload));

        $values = $payload['exception']['values'];
        self::assertSame([\RuntimeException::class, \LogicException::class], array_column($values, 'type'));
        self::assertSame('DB gone', $values[0]['value']);
        $frames = $values[1]['stacktrace']['frames'];
        // Outermost first, the throw site last.
        self::assertSame('[throw]', $frames[array_key_last($frames)]['function']);
        self::assertSame(__FILE__, $frames[array_key_last($frames)]['filename']);
    }

    public function testLevelsBecomeSentrysLevels(): void
    {
        $level = static fn(string $psr): string => Event::payload($psr, 'm', [], 'e', '', 0)['level'];
        self::assertSame(
            ['fatal', 'fatal', 'fatal', 'error', 'warning', 'info', 'info', 'debug'],
            array_map($level, [
                LogLevel::EMERGENCY,
                LogLevel::ALERT,
                LogLevel::CRITICAL,
                LogLevel::ERROR,
                LogLevel::WARNING,
                LogLevel::NOTICE,
                LogLevel::INFO,
                LogLevel::DEBUG,
            ]),
        );
        $bare = Event::payload(LogLevel::ERROR, 'm', [], 'e', '', 0);
        foreach (['server_name', 'release', 'exception', 'request', 'extra'] as $absent) {
            self::assertArrayNotHasKey($absent, $bare);
        }
    }
}
