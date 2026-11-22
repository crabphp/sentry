<?php

declare(strict_types=1);

namespace Crab\Sentry;

/**
 * Where events go and the key they are sent with, read from a Sentry DSN: https://{key}@{host}[:port]/{project}.
 */
final readonly class Dsn
{
    private function __construct(
        /** The project's store endpoint: {scheme}://{host}[:port]/api/{project}/store/. */
        public string $endpoint,
        #[\SensitiveParameter]
        public string $key,
    ) {}

    /** The DSN's endpoint and key; null for an empty or malformed one. */
    public static function parse(#[\SensitiveParameter] string $dsn): ?self
    {
        $dsn = trim($dsn);
        if ($dsn === '') {
            return null;
        }
        $parts = parse_url($dsn);
        if (!is_array($parts)) {
            return null;
        }
        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        $key = $parts['user'] ?? '';
        $project = trim((string) ($parts['path'] ?? ''), '/');
        if (
            !in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || $key === ''
            || $project === ''
            || !ctype_digit($project)
        ) {
            return null;
        }
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        return new self("{$scheme}://{$host}{$port}/api/{$project}/store/", $key);
    }

    public function __debugInfo(): array
    {
        return ['endpoint' => $this->endpoint, 'key' => '(hidden)'];
    }
}
