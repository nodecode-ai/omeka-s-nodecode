<?php

declare(strict_types=1);

namespace NodecodeAi\Security;

/**
 * Strips API keys and Bearer credentials from error strings before they reach
 * UI views, flash messages, or PHP error handlers.
 */
final class Redactor
{
    public static function redact(string $text, ?string $configuredSecret = null): string
    {
        $sanitized = $text;

        if ($configuredSecret !== null && trim($configuredSecret) !== '') {
            $sanitized = str_replace(trim($configuredSecret), '[REDACTED]', $sanitized);
        }

        // Redact Authorization: Bearer tokens
        $sanitized = (string) preg_replace(
            '/\b(Bearer\s+)[A-Za-z0-9._~+\/-]+/i',
            '$1[REDACTED]',
            $sanitized
        );

        // Redact common API key prefixes (nc_, sk-, etc.)
        $sanitized = (string) preg_replace(
            '/\b(?:nc_[A-Za-z0-9_-]{8,}|sk-[A-Za-z0-9_-]{12,})\b/',
            '[REDACTED]',
            $sanitized
        );

        return $sanitized;
    }
}
