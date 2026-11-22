<?php

declare(strict_types=1);

namespace Crab\Contracts\Sentry;

/**
 * Sends an error to Sentry or a Sentry-compatible tracker (Crab Trap, Harbor). Reporting never throws and never makes
 * its caller wait on the tracker: a failure to report is lost, never the caller's failure.
 */
interface Reporter
{
    /**
     * Reports one error: a PSR-3 level, its message with {placeholders}, and its context. An exception under
     * context['exception'] is sent with its chain and stack; context['method'] and context['path'] become the request;
     * other scalar context goes along as extra data, but never a key that names a secret (password, token, key, ...).
     *
     * @param array<string, mixed> $context
     */
    public function report(string $level, string $message, array $context = []): void;
}
