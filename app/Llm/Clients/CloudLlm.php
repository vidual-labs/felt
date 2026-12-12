<?php

declare(strict_types=1);

namespace App\Llm\Clients;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Beta\Messages\BetaWebSearchResultBlock;
use Anthropic\Beta\Messages\BetaWebSearchToolResultBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use App\Enums\DataClassification;
use App\Llm\Exceptions\ClassificationViolation;
use App\Llm\Exceptions\LlmException;
use App\Llm\Exceptions\LlmRefused;
use App\Llm\LlmClient;
use App\Llm\LlmRequest;
use App\Llm\LlmResponse;
use App\Llm\SchemaSanitizer;

/**
 * Anthropic (Claude) with web search. Public data only.
 */
final class CloudLlm implements LlmClient
{
    private const MAX_CONTINUATIONS = 3;

    public function __construct(
        private readonly Client $client,
        private readonly string $model,
        private readonly string $effort = 'high',
        private readonly int $maxTokens = 16000,
        private readonly int $webSearchMaxUses = 8,
    ) {}

    public function name(): string
    {
        return 'cloud:'.$this->model;
    }

    public function isCloud(): bool
    {
        return true;
    }

    public function supportsWebSearch(): bool
    {
        return true;
    }

    public function isFake(): bool
    {
        return false;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        // Guard inside the client as well as in the router: this class must never see confidential data.
        if ($request->classification !== DataClassification::Public) {
            throw ClassificationViolation::cloud($this->name());
        }

        $outputConfig = ['effort' => self::effort($this->effort)];
        $tools = null;

        if ($request->webSearch) {
            // Structured output is not combined with web search: the answer is validated client-side instead.
            $tools = [['type' => 'web_search_20260318', 'name' => 'web_search', 'maxUses' => $this->webSearchMaxUses]];
        } elseif ($request->schema !== null) {
            $outputConfig['format'] = [
                'type' => 'json_schema',
                'schema' => SchemaSanitizer::forProvider($request->schema),
            ];
        }

        $messages = [['role' => 'user', 'content' => $request->prompt]];
        $text = '';
        $citations = [];
        $inputTokens = 0;
        $outputTokens = 0;

        try {
            for ($turn = 0; $turn <= self::MAX_CONTINUATIONS; $turn++) {
                $message = $this->client->beta->messages->create(
                    maxTokens: $request->maxTokens ?? $this->maxTokens,
                    messages: $messages,
                    model: $this->model,
                    fallbacks: 'default',
                    outputConfig: $outputConfig,
                    system: $request->system,
                    thinking: ['type' => 'adaptive'],
                    tools: $tools,
                    betas: ['server-side-fallback-2026-07-01'],
                );

                $inputTokens += $message->usage->inputTokens;
                $outputTokens += $message->usage->outputTokens;

                if ($message->stopReason === 'refusal') {
                    throw new LlmRefused(sprintf(
                        'The model declined the request (%s).',
                        $message->stopDetails->category ?? 'no category',
                    ));
                }

                foreach ($message->content as $block) {
                    if ($block instanceof BetaTextBlock) {
                        $text .= $block->text;
                    } elseif ($block instanceof BetaWebSearchToolResultBlock && is_array($block->content)) {
                        foreach ($block->content as $result) {
                            if ($result instanceof BetaWebSearchResultBlock) {
                                $citations[$result->url] = ['url' => $result->url, 'title' => $result->title];
                            }
                        }
                    }
                }

                // Server tools can pause a long turn; continue it by sending the partial answer back.
                if ($message->stopReason !== 'pause_turn') {
                    break;
                }
                $messages[] = ['role' => 'assistant', 'content' => $message->content];
            }
        } catch (APIException $e) {
            throw new LlmException('Anthropic API error: '.$e->getMessage(), previous: $e);
        }

        return new LlmResponse(
            text: $text,
            driver: $this->name(),
            citations: array_values($citations),
            inputTokens: $inputTokens,
            outputTokens: $outputTokens,
        );
    }

    /**
     * @return 'low'|'medium'|'high'|'xhigh'|'max'
     */
    private static function effort(string $configured): string
    {
        return match ($configured) {
            'low', 'medium', 'high', 'xhigh', 'max' => $configured,
            default => 'high',
        };
    }
}
