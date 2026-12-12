<?php

declare(strict_types=1);

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Llm\Clients\CloudLlm;
use App\Llm\Clients\FakeLlm;
use App\Llm\Clients\LocalLlm;
use App\Llm\LlmClient;
use App\Llm\LlmRouter;
use App\Llm\PromptRenderer;
use App\Llm\StructuredOutput;
use App\Support\JsonSchemaValidator;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

final class LlmServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(JsonSchemaValidator::class);
        $this->app->singleton(PromptRenderer::class);

        $this->app->singleton(LlmRouter::class, function (Application $app): LlmRouter {
            /** @var array<string, mixed> $config */
            $config = config('felt.llm');

            return new LlmRouter(
                cloud: $this->cloudClient($app, $config),
                local: $this->localClient($app, $config),
                publicDriver: (string) $config['public_driver'],
            );
        });

        $this->app->singleton(StructuredOutput::class, fn (Application $app): StructuredOutput => new StructuredOutput(
            $app->make(LlmRouter::class),
            $app->make(PromptRenderer::class),
            $app->make(JsonSchemaValidator::class),
            (int) config('felt.llm.structured_retries', 2),
        ));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function cloudClient(Application $app, array $config): LlmClient
    {
        $cloud = (array) $config['cloud'];
        if ((bool) $config['fake'] || empty($cloud['api_key'])) {
            return new FakeLlm(cloud: true);
        }

        $client = new AnthropicClient(
            apiKey: (string) $cloud['api_key'],
            requestOptions: [
                'transporter' => new GuzzleClient(['timeout' => (float) $cloud['timeout']]),
                'maxRetries' => 2,
            ],
        );

        return new CloudLlm(
            client: $client,
            model: (string) $cloud['model'],
            effort: (string) $cloud['effort'],
            maxTokens: (int) $cloud['max_tokens'],
            webSearchMaxUses: (int) $cloud['web_search_max_uses'],
        );
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function localClient(Application $app, array $config): LlmClient
    {
        $local = (array) $config['local'];
        if ((bool) $config['fake'] || empty($local['base_url'])) {
            return new FakeLlm(cloud: false);
        }

        return new LocalLlm(
            http: $app->make(HttpFactory::class),
            baseUrl: (string) $local['base_url'],
            model: (string) $local['model'],
            apiKey: isset($local['api_key']) ? (string) $local['api_key'] : null,
            maxTokens: (int) $local['max_tokens'],
            timeout: (int) $local['timeout'],
        );
    }
}
