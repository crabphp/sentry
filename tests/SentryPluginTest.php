<?php

declare(strict_types=1);

namespace Crab\Sentry\Tests;

use Crab\App;
use Crab\Config\Config;
use Crab\Contracts\Config\InvalidSettings;
use Crab\Contracts\HttpClient\Client;
use Crab\Contracts\Sentry\Reporter;
use Crab\HttpClient\FakeClient;
use Crab\Sentry\ArrayReporter;
use Crab\Sentry\HttpReporter;
use Crab\Sentry\NullReporter;
use Crab\Sentry\SentryPlugin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SentryPluginTest extends TestCase
{
    public function testWithoutADsnNothingIsReported(): void
    {
        self::assertInstanceOf(NullReporter::class, self::app([])->container->get(Reporter::class));
    }

    public function testADsnSendsToItsTrackerAsTheAppsHostAndEnvironment(): void
    {
        $app = self::app(['dsn' => 'https://pubkey@h.example.com/5'], ['app' => [
            'url' => 'https://app.example.com',
            'debug' => false,
        ]]);
        $http = new FakeClient(['POST https://h.example.com/api/5/store/' => FakeClient::response(200, [])]);
        $app->container->instance(Client::class, $http);
        $reporter = $app->container->get(Reporter::class);
        self::assertInstanceOf(HttpReporter::class, $reporter);
        $reporter->report('error', 'Boom');
        $body = json_decode((string) $http->sent('POST https://h.example.com/api/5/store/')[0]->getBody(), true);
        self::assertSame(['production', 'app.example.com'], [$body['environment'], $body['server_name']]);
        self::assertSame('error', SentryPlugin::threshold($app->container));
    }

    public function testAnAppsTestsReportIntoAnArray(): void
    {
        $app = self::app(['reporter' => 'array', 'dsn' => 'https://pubkey@h.example.com/5']);
        $app->container->get(Reporter::class)->report('error', 'Boom');
        self::assertSame('Boom', $app->container->get(ArrayReporter::class)->reports()[0]['message']);
    }

    public function testAMalformedDsnIsRefusedWithoutRepeatingIt(): void
    {
        try {
            self::app(['dsn' => 'https://h.example.com/not-a-project'])->container->get(Reporter::class);
            self::fail('A malformed DSN was taken.');
        } catch (\InvalidArgumentException $error) {
            self::assertStringContainsString('sentry.dsn is not a DSN', $error->getMessage());
            self::assertStringNotContainsString('h.example.com', $error->getMessage());
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidSettings(): iterable
    {
        yield 'dsn' => [['dsn' => 5], 'sentry.dsn'];
        yield 'reporter' => [['reporter' => 'stdout'], 'sentry.reporter'];
        yield 'environment' => [['environment' => []], 'sentry.environment'];
        yield 'server_name' => [['server_name' => 1], 'sentry.server_name'];
        yield 'release' => [['release' => false], 'sentry.release'];
        yield 'threshold' => [['threshold' => 'fatal'], 'sentry.threshold'];
        yield 'timeout' => [['timeout' => 0], 'sentry.timeout'];
        yield 'unknown' => [['dns' => 'x'], 'sentry.dns'];
    }

    /** @param array<string, mixed> $sentry */
    #[DataProvider('invalidSettings')]
    public function testEveryWrongSettingIsNamed(array $sentry, string $key): void
    {
        try {
            self::app($sentry)->container->get(Reporter::class);
            self::fail("{$key} was taken.");
        } catch (InvalidSettings $error) {
            self::assertStringContainsString($key, $error->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $sentry
     * @param array<string, mixed> $more
     */
    private static function app(array $sentry, array $more = []): App
    {
        $app = new App(new Config(['sentry' => $sentry, ...$more]));
        $app->register(SentryPlugin::class);
        return $app;
    }
}
