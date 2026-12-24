<?php

declare(strict_types=1);

namespace Crab\Sentry;

use Psr\Log\LogLevel;

/**
 * One error as Sentry's store endpoint takes it: the level, the message with its {placeholders} filled, the exception
 * chain with stacks (oldest cause first), the request, and the remaining scalar context as extra data. A context key
 * that names a secret (password, secret, token, key, auth, cookie, credential) is never filled in nor sent.
 */
final class Event
{
    private const array SENSITIVE = ['password', 'secret', 'token', 'key', 'auth', 'cookie', 'credential'];

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function payload(
        string $level,
        string $message,
        array $context,
        string $environment,
        string $serverName,
        int $timestamp,
        string $release = '',
    ): array {
        $payload = [
            'event_id' => bin2hex(random_bytes(16)),
            'timestamp' => $timestamp,
            'platform' => 'php',
            'level' => match (strtolower($level)) {
                LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY => 'fatal',
                LogLevel::WARNING => 'warning',
                LogLevel::NOTICE, LogLevel::INFO => 'info',
                LogLevel::DEBUG => 'debug',
                default => 'error',
            },
            'environment' => $environment,
            'message' => ['formatted' => self::interpolate($message, $context)],
        ];
        if ($serverName !== '') {
            $payload['server_name'] = $serverName;
        }
        if ($release !== '') {
            $payload['release'] = $release;
        }
        $exception = $context['exception'] ?? null;
        if ($exception instanceof \Throwable) {
            $payload['exception'] = ['values' => self::exceptions($exception)];
        }
        if (is_string($context['method'] ?? null) && is_string($context['path'] ?? null)) {
            $payload['request'] = ['method' => $context['method'], 'url' => $context['path']];
        }
        $extra = self::extra($context);
        if ($extra !== []) {
            $payload['extra'] = $extra;
        }
        // An error often quotes the bytes it failed on. What JSON cannot hold would lose the whole report.
        array_walk_recursive($payload, static function (mixed &$value): void {
            if (is_string($value)) {
                $value = mb_scrub($value, 'UTF-8');
            } elseif (is_float($value) && !is_finite($value)) {
                // Not a cast, which PHP 8.5 warns of.
                $value = var_export($value, true);
            }
        });
        return $payload;
    }

    /**
     * The exception and its causes, oldest first, each with its stack (outermost frame first, the throw site last).
     * A frame's arguments are never sent: one can be a password.
     *
     * @return list<array<string, mixed>>
     */
    private static function exceptions(\Throwable $error): array
    {
        $chain = [];
        for ($current = $error; $current !== null; $current = $current->getPrevious()) {
            $chain[] = $current;
        }
        $values = [];
        foreach (array_reverse($chain) as $item) {
            $frames = [['filename' => $item->getFile(), 'lineno' => $item->getLine(), 'function' => '[throw]']];
            foreach ($item->getTrace() as $frame) {
                $entry = [];
                if (is_string($frame['file'] ?? null)) {
                    $entry['filename'] = $frame['file'];
                }
                if (is_int($frame['line'] ?? null)) {
                    $entry['lineno'] = $frame['line'];
                }
                $function = ($frame['class'] ?? '') . ($frame['type'] ?? '') . $frame['function'];
                if ($function !== '') {
                    $entry['function'] = $function;
                }
                if ($entry !== []) {
                    $frames[] = $entry;
                }
            }
            $values[] = [
                'type' => $item::class,
                'value' => $item->getMessage(),
                'stacktrace' => ['frames' => array_reverse($frames)],
            ];
        }
        return $values;
    }

    /** @param array<string, mixed> $context */
    private static function interpolate(string $message, array $context): string
    {
        $replace = [];
        foreach ($context as $key => $value) {
            if (self::sensitive((string) $key)) {
                continue;
            }
            if (is_bool($value)) {
                $replace['{' . $key . '}'] = $value ? 'true' : 'false';
            } elseif (is_float($value) && !is_finite($value)) {
                $replace['{' . $key . '}'] = var_export($value, true);
            } elseif (is_string($value) || is_int($value) || is_float($value) || $value instanceof \Stringable) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }
        return strtr($message, $replace);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private static function extra(array $context): array
    {
        $extra = [];
        foreach ($context as $key => $value) {
            if ($key === 'exception' || self::sensitive((string) $key)) {
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $extra[$key] = $value;
            }
        }
        return $extra;
    }

    private static function sensitive(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::SENSITIVE as $word) {
            if (str_contains($lower, $word)) {
                return true;
            }
        }
        return false;
    }
}
