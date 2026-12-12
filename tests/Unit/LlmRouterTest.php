<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DataClassification;
use App\Llm\Exceptions\ClassificationViolation;
use App\Llm\Exceptions\LlmUnavailable;
use App\Llm\LlmRequest;
use App\Llm\LlmRouter;
use PHPUnit\Framework\TestCase;
use Tests\Support\RecordingLlm;

final class LlmRouterTest extends TestCase
{
    private function request(DataClassification $classification, bool $webSearch = false): LlmRequest
    {
        return new LlmRequest('test', 'system', 'prompt', $classification, webSearch: $webSearch);
    }

    public function test_confidential_requests_go_to_the_local_client(): void
    {
        $cloud = new RecordingLlm(cloud: true);
        $local = new RecordingLlm(cloud: false);
        $router = new LlmRouter($cloud, $local);

        $router->complete($this->request(DataClassification::ClientConfidential));

        $this->assertCount(0, $cloud->requests);
        $this->assertCount(1, $local->requests);
    }

    public function test_confidential_requests_never_fall_back_to_the_cloud(): void
    {
        $cloud = new RecordingLlm(cloud: true);
        $router = new LlmRouter($cloud, null);

        try {
            $router->complete($this->request(DataClassification::ClientConfidential));
            $this->fail('Expected LlmUnavailable.');
        } catch (LlmUnavailable) {
            $this->assertCount(0, $cloud->requests);
        }
    }

    public function test_confidential_requests_ignore_a_cloud_public_driver_preference(): void
    {
        $cloud = new RecordingLlm(cloud: true);
        $local = new RecordingLlm(cloud: false);
        $router = new LlmRouter($cloud, $local, publicDriver: 'cloud');

        $this->assertSame($local, $router->clientFor($this->request(DataClassification::ClientConfidential)));
    }

    public function test_a_cloud_client_in_the_local_slot_is_rejected(): void
    {
        $impostor = new RecordingLlm(cloud: true);
        $router = new LlmRouter(null, $impostor);

        $this->expectException(ClassificationViolation::class);

        try {
            $router->complete($this->request(DataClassification::ClientConfidential));
        } finally {
            $this->assertCount(0, $impostor->requests);
        }
    }

    public function test_web_search_is_refused_for_confidential_data(): void
    {
        $router = new LlmRouter(new RecordingLlm(cloud: true, webSearch: true), new RecordingLlm(cloud: false));

        $this->expectException(ClassificationViolation::class);
        $router->complete($this->request(DataClassification::ClientConfidential, webSearch: true));
    }

    public function test_public_web_search_goes_to_a_client_that_supports_it(): void
    {
        $cloud = new RecordingLlm(cloud: true, webSearch: true);
        $local = new RecordingLlm(cloud: false);
        $router = new LlmRouter($cloud, $local, publicDriver: 'local');

        $this->assertSame($cloud, $router->clientFor($this->request(DataClassification::Public, webSearch: true)));
    }

    public function test_public_requests_follow_the_driver_preference(): void
    {
        $cloud = new RecordingLlm(cloud: true);
        $local = new RecordingLlm(cloud: false);

        $this->assertSame($cloud, (new LlmRouter($cloud, $local, 'cloud'))->clientFor($this->request(DataClassification::Public)));
        $this->assertSame($local, (new LlmRouter($cloud, $local, 'local'))->clientFor($this->request(DataClassification::Public)));
        $this->assertSame($local, (new LlmRouter(null, $local, 'cloud'))->clientFor($this->request(DataClassification::Public)));
    }

    public function test_no_client_at_all_is_reported(): void
    {
        $this->expectException(LlmUnavailable::class);
        (new LlmRouter(null, null))->complete($this->request(DataClassification::Public));
    }

    public function test_highest_classification_wins(): void
    {
        $this->assertSame(DataClassification::ClientConfidential, DataClassification::highest(DataClassification::Public, DataClassification::ClientConfidential));
        $this->assertSame(DataClassification::Public, DataClassification::highest(DataClassification::Public));
        $this->assertFalse(DataClassification::ClientConfidential->allowsCloud());
    }
}
