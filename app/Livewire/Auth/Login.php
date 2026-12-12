<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Agency login. There is no self-registration: operators are created with `php artisan felt:user`
 * or from the FELT_ADMIN_* settings on first start.
 */
#[Layout('layouts.guest')]
#[Title('Sign in')]
final class Login extends Component
{
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    public function login(): RedirectResponse
    {
        $this->validate();

        $key = Str::transliterate(Str::lower($this->email).'|'.request()->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => sprintf('Too many sign-in attempts. Try again in %d seconds.', RateLimiter::availableIn($key)),
            ]);
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($key);
            $this->reset('password');

            throw ValidationException::withMessages(['email' => 'These credentials do not match an operator account.']);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        return redirect()->intended(route('projects.index'));
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }
}
