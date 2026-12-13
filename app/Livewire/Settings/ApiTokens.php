<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Personal API tokens for `GET /api/projects/{id}/spec`. Tokens only carry the `spec:read` ability.
 */
#[Layout('layouts.app')]
#[Title('API tokens')]
final class ApiTokens extends Component
{
    public const ABILITY = 'spec:read';

    #[Validate('required|string|max:80')]
    public string $name = '';

    /** Shown exactly once after creation. */
    public ?string $plainToken = null;

    public function create(): void
    {
        $this->validate();
        $this->plainToken = $this->user()->createToken(trim($this->name), [self::ABILITY], self::expiresAt())->plainTextToken;
        $this->reset('name');
        unset($this->tokens);
    }

    /** When a token created now expires, from `felt.api_token_days` (0: never). */
    public static function expiresAt(): ?CarbonImmutable
    {
        $days = (int) config('felt.api_token_days');

        return $days > 0 ? CarbonImmutable::now()->addDays($days) : null;
    }

    public function revoke(int $tokenId): void
    {
        $this->user()->tokens()->whereKey($tokenId)->delete();
        $this->plainToken = null;
        unset($this->tokens);
    }

    /**
     * @return Collection<int, PersonalAccessToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        /** @var Collection<int, PersonalAccessToken> $tokens */
        $tokens = $this->user()->tokens()->latest()->get();

        return $tokens;
    }

    public function render(): View
    {
        return view('livewire.settings.api-tokens');
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
