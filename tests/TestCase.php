<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests never call live APIs: any HTTP request that is not faked explicitly fails the test.
        Http::preventStrayRequests();
        $this->withoutVite();
    }
}
