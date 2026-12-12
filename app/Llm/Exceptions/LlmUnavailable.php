<?php

declare(strict_types=1);

namespace App\Llm\Exceptions;

final class LlmUnavailable extends LlmException
{
    public static function local(): self
    {
        return new self('No local model is configured. Client confidential data cannot be processed (it never falls back to the cloud). Set LOCAL_LLM_BASE_URL.');
    }

    public static function forPublic(): self
    {
        return new self('No language model is configured for public data. Set ANTHROPIC_API_KEY or LOCAL_LLM_BASE_URL.');
    }

    public static function webSearch(): self
    {
        return new self('Web research needs a model with web search (Anthropic). Set ANTHROPIC_API_KEY.');
    }
}
