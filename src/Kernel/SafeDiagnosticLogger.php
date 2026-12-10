<?php

declare(strict_types=1);

namespace Dusk\Kernel;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;

final class SafeDiagnosticLogger extends AbstractLogger
{
    /** @param array<string, mixed> $context */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if (
            !in_array($level, [
            LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR, LogLevel::WARNING,
            ], true)
        ) {
            return;
        }

        // Framework exception messages and context can contain request or connection details.
        $event = ($context['exception'] ?? null) instanceof Throwable ? 'exception' : 'diagnostic';
        error_log("DUSK framework $event ($level).");
    }
}
