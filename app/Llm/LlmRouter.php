<?php

declare(strict_types=1);

namespace App\Llm;

use App\Enums\DataClassification;
use App\Llm\Exceptions\ClassificationViolation;
use App\Llm\Exceptions\LlmUnavailable;

/**
 * Single entry point for every language model call.
 *
 * Rule: client_confidential requests only ever reach a non-cloud (local) client.
 * There is no fallback from local to cloud. Web search is only allowed on public data.
 */
final class LlmRouter
{
    public function __construct(
        private readonly ?LlmClient $cloud,
        private readonly ?LlmClient $local,
        private readonly string $publicDriver = 'cloud',
    ) {}

    public function clientFor(LlmRequest $request): LlmClient
    {
        if ($request->classification === DataClassification::ClientConfidential) {
            if ($request->webSearch) {
                throw ClassificationViolation::webSearch();
            }
            if ($this->local === null) {
                throw LlmUnavailable::local();
            }
            if ($this->local->isCloud()) {
                // Misconfiguration: the "local" slot holds a client that leaves the installation.
                throw ClassificationViolation::cloud($this->local->name());
            }

            return $this->local;
        }

        if ($request->webSearch) {
            foreach ([$this->cloud, $this->local] as $client) {
                if ($client !== null && $client->supportsWebSearch()) {
                    return $client;
                }
            }
            throw LlmUnavailable::webSearch();
        }

        $preferred = $this->publicDriver === 'local' ? [$this->local, $this->cloud] : [$this->cloud, $this->local];
        foreach ($preferred as $client) {
            if ($client !== null) {
                return $client;
            }
        }

        throw LlmUnavailable::forPublic();
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $client = $this->clientFor($request);

        // Defence in depth: re-check right before the call.
        if ($client->isCloud() && ! $request->classification->allowsCloud()) {
            throw ClassificationViolation::cloud($client->name());
        }

        return $client->complete($request);
    }

    public function cloud(): ?LlmClient
    {
        return $this->cloud;
    }

    public function local(): ?LlmClient
    {
        return $this->local;
    }
}
