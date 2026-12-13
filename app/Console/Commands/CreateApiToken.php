<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Livewire\Settings\ApiTokens;
use App\Models\User;
use Illuminate\Console\Command;

final class CreateApiToken extends Command
{
    protected $signature = 'felt:token {email : Operator who owns the token} {name=cli : Token name}';

    protected $description = 'Create a read-only API token (spec:read) for an operator';

    public function handle(): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No operator with that email. Create one with php artisan felt:user.');

            return self::FAILURE;
        }

        $token = $user->createToken((string) $this->argument('name'), [ApiTokens::ABILITY], ApiTokens::expiresAt());
        $this->line($token->plainTextToken);
        $this->comment('Store it now; it cannot be shown again.');

        return self::SUCCESS;
    }
}
