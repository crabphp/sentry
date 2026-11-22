<?php

declare(strict_types=1);

namespace Crab\Sentry;

use Crab\Contracts\Sentry\Reporter;

/**
 * Keeps what it is given, for an application's tests to assert on what would have been reported. Bound by the plugin
 * as itself when sentry.reporter is "array".
 */
final class ArrayReporter implements Reporter
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    private array $reports = [];

    public function report(string $level, string $message, array $context = []): void
    {
        $this->reports[] = ['level' => $level, 'message' => $message, 'context' => $context];
    }

    /** @return list<array{level: string, message: string, context: array<string, mixed>}> */
    public function reports(): array
    {
        return $this->reports;
    }

    public function clear(): void
    {
        $this->reports = [];
    }
}
