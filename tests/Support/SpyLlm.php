<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Llm\LlmClient;
use App\Llm\LlmRequest;
use App\Llm\LlmResponse;

/**
 * Wraps a client and records every request that reaches it.
 */
final class SpyLlm implements LlmClient
{
    /** @var list<LlmRequest> */
    public array $requests = [];

    /** @param  bool|null  $reportsFake  override isFake(), e.g. to make a fake stand in for a live client */
    public function __construct(
        private readonly LlmClient $inner,
        private readonly ?bool $reportsFake = null,
    ) {}

    public function name(): string
    {
        return $this->inner->name();
    }

    public function isCloud(): bool
    {
        return $this->inner->isCloud();
    }

    public function supportsWebSearch(): bool
    {
        return $this->inner->supportsWebSearch();
    }

    public function isFake(): bool
    {
        return $this->reportsFake ?? $this->inner->isFake();
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;

        return $this->inner->complete($request);
    }
}
