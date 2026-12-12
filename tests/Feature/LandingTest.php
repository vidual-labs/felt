<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_the_landing_page_with_a_sign_in_link(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Personas you can', false)
            ->assertSee(route('login'), false)
            ->assertSee(config('felt.brand.github_url'), false);
    }

    public function test_the_landing_page_offers_to_talk_to_vidual(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Talk to vidual')
            ->assertSee('href="'.config('felt.brand.vidual_url').'"', false);
    }

    public function test_the_landing_page_says_where_to_get_a_commercial_license(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Commercial use needs a license from')
            ->assertSee('Commercial license');
    }

    public function test_the_landing_page_does_not_reveal_the_version(): void
    {
        $this->get('/')->assertOk()->assertDontSee('felt '.config('felt.version'));
    }

    public function test_the_landing_page_loads_no_third_party_assets(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertIsString($html);
        preg_match_all('/<(?:script|link|img)[^>]+(?:src|href)="(https?:\/\/[^"]+)"/i', $html, $matches);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        foreach ($matches[1] as $url) {
            $this->assertSame($appHost, parse_url($url, PHP_URL_HOST), "Third-party asset on the landing page: {$url}");
        }
    }

    public function test_signed_in_operators_go_straight_to_their_clients(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect(route('projects.index'));
    }

    public function test_guests_go_to_the_login_form_when_the_landing_page_is_disabled(): void
    {
        config(['felt.landing.enabled' => false]);

        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_app_and_login_pages_bootstrap_the_theme_before_first_paint(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee("localStorage.getItem('felt-theme')", false)
            ->assertSee('data-theme-toggle', false)
            ->assertSee('favicon.svg', false);

        $this->actingAs(User::factory()->create())
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee("localStorage.getItem('felt-theme')", false)
            ->assertSee('data-theme-toggle', false);
    }
}
