<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Removes credentials from text before it is stored or shown (exception messages can contain request URLs).
 */
final class Redact
{
    public static function secrets(string $text): string
    {
        return (string) preg_replace(
            [
                '/((?:access_token|api_key|key|token|client_secret|refresh_token)=)[^&\s"\']+/i',
                '/(Bearer\s+)[A-Za-z0-9._\-~+\/]+=*/i',
                '/(sk-ant-[a-z0-9]*-?)[A-Za-z0-9_\-]+/i',
            ],
            ['$1[redacted]', '$1[redacted]', '$1[redacted]'],
            $text,
        );
    }
}
