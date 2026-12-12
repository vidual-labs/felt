<?php

declare(strict_types=1);

namespace App\Llm;

interface LlmClient
{
    /**
     * Short identifier shown in the UI and stored with generated records, e.g. "cloud:claude-opus-5-5".
     */
    public function name(): string;

    /**
     * True if this client sends data off the installation (a third-party API).
     * The router never hands client_confidential requests to such a client.
     */
    public function isCloud(): bool;

    public function supportsWebSearch(): bool;

    public function isFake(): bool;

    public function complete(LlmRequest $request): LlmResponse;
}
