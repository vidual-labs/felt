<?php

declare(strict_types=1);

namespace App\Llm\Exceptions;

/**
 * Thrown when client_confidential data would be sent to a cloud model or used with web search.
 * This is a programming error, never a recoverable condition: do not catch it to retry elsewhere.
 */
final class ClassificationViolation extends LlmException
{
    public static function cloud(string $client): self
    {
        return new self("Refusing to send client_confidential data to cloud model [{$client}].");
    }

    public static function webSearch(): self
    {
        return new self('Web search is not allowed for client_confidential requests.');
    }
}
