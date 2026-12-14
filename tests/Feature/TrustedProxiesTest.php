<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Tests\TestCase;

final class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    private const array FORWARDED_HTTPS = [
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'felt.example.agency',
        'X-Forwarded-Port' => '443',
    ];

    protected function tearDown(): void
    {
        TrustProxies::flushState();

        parent::tearDown();
    }

    public function test_forwarded_headers_are_ignored_by_default(): void
    {
        $this->bootWithTrustedProxies(null);

        $this->get('/', self::FORWARDED_HTTPS)
            ->assertOk()
            ->assertDontSee('https://felt.example.agency/login', false);
    }

    public function test_a_trusted_proxy_makes_links_use_the_forwarded_scheme_and_host(): void
    {
        $this->bootWithTrustedProxies('*');

        $this->get('/', self::FORWARDED_HTTPS)
            ->assertOk()
            ->assertSee('https://felt.example.agency/login', false);
    }

    public function test_a_proxy_list_only_trusts_the_listed_addresses(): void
    {
        $this->bootWithTrustedProxies('10.0.0.1, 192.168.0.0/16');

        $this->get('/', self::FORWARDED_HTTPS)
            ->assertOk()
            ->assertDontSee('https://felt.example.agency/login', false);

        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])
            ->get('/', self::FORWARDED_HTTPS)
            ->assertOk()
            ->assertSee('https://felt.example.agency/login', false);
    }

    private function bootWithTrustedProxies(?string $setting): void
    {
        TrustProxies::flushState();
        config(['felt.trusted_proxies' => $setting]);
        (new AppServiceProvider($this->app))->boot();
    }
}
