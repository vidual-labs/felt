<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

final class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $project = Project::factory()->create();

        $this->get('/')->assertRedirect('/login');
        $this->get('/projects')->assertRedirect('/login');
        $this->get(route('projects.show', $project))->assertRedirect('/login');
        $this->get(route('projects.spec.download', $project))->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_there_is_no_self_registration(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_an_operator_can_sign_in_and_out(): void
    {
        $user = User::factory()->create(['email' => 'ops@agency.test', 'password' => 'correct horse battery']);

        Livewire::test(Login::class)
            ->set('email', 'ops@agency.test')
            ->set('password', 'correct horse battery')
            ->call('login')
            ->assertRedirect(route('projects.index'));

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_wrong_credentials_are_rejected(): void
    {
        User::factory()->create(['email' => 'ops@agency.test', 'password' => 'correct horse battery']);

        Livewire::test(Login::class)
            ->set('email', 'ops@agency.test')
            ->set('password', 'wrong')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_the_admin_is_created_from_the_environment_once(): void
    {
        config(['felt.admin.email' => 'admin@agency.test', 'felt.admin.password' => 'a-long-enough-password', 'felt.admin.name' => 'Admin']);

        $first = Artisan::call('felt:user', ['--from-env' => true]);
        $second = Artisan::call('felt:user', ['--from-env' => true]);

        $this->assertSame([0, 0], [$first, $second]);

        $this->assertSame(1, User::query()->where('email', 'admin@agency.test')->count());
    }

    public function test_weak_passwords_are_refused_by_the_user_command(): void
    {
        $this->assertSame(1, Artisan::call('felt:user', ['--email' => 'a@b.test', '--name' => 'A', '--password' => 'short']));
        $this->assertSame(0, User::query()->count());
    }
}
