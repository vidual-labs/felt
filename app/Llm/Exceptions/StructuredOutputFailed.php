<?php

declare(strict_types=1);

namespace App\Llm\Exceptions;

final class StructuredOutputFailed extends LlmException
{
    /**
     * @param  list<string>  $errors
     */
    public static function after(int $attempts, string $purpose, array $errors): self
    {
        return new self(sprintf(
            'Model output for [%s] did not match the schema after %d attempt(s): %s',
            $purpose,
            $attempts,
            implode('; ', array_slice($errors, 0, 5)),
        ));
    }
}
