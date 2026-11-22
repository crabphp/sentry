<?php

declare(strict_types=1);

namespace Crab\Sentry;

use Crab\Contracts\Sentry\Reporter;

/** Reports nothing: the reporter while no DSN is set, so that reporting can stay wired in every environment. */
final readonly class NullReporter implements Reporter
{
    public function report(string $level, string $message, array $context = []): void {}
}
