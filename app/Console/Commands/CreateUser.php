<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates or updates an agency operator. With --from-env it reads FELT_ADMIN_* and does nothing
 * when those are empty, so it is safe to run on every container start.
 */
final class CreateUser extends Command
{
    protected $signature = 'felt:user
        {--name= : Display name}
        {--email= : Login email}
        {--password= : Password (prompted when omitted)}
        {--from-env : Read FELT_ADMIN_NAME, FELT_ADMIN_EMAIL and FELT_ADMIN_PASSWORD}';

    protected $description = 'Create or update an agency operator account';

    public function handle(): int
    {
        if ($this->option('from-env')) {
            $name = (string) config('felt.admin.name');
            $email = (string) config('felt.admin.email');
            $password = (string) config('felt.admin.password');
            if ($email === '' || $password === '') {
                $this->line('FELT_ADMIN_EMAIL or FELT_ADMIN_PASSWORD is empty; no operator created.');

                return self::SUCCESS;
            }
            if (User::query()->where('email', $email)->exists()) {
                $this->line("Operator {$email} already exists; left unchanged.");

                return self::SUCCESS;
            }
        } else {
            $email = (string) ($this->option('email') ?: text('Email', required: true));
            $name = (string) ($this->option('name') ?: text('Name', default: strstr($email, '@', true) ?: $email, required: true));
            $password = (string) ($this->option('password') ?: password('Password (min. 12 characters)', required: true));
        }

        $name = $name !== '' ? $name : 'Agency admin';
        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:12'],
        ]);
        $validator->after(static function ($v) use ($password): void {
            if (in_array(strtolower($password), ['change-me', 'change-me-please', 'password', 'password123', 'felt-password'], true)) {
                $v->errors()->add('password', 'Choose a real password, not the placeholder from the example configuration.');
            }
        });
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $created = ! $user->exists;
        $user->fill(['name' => $name, 'password' => $password])->save();

        $this->info(($created ? 'Created' : 'Updated')." operator {$email}.");

        return self::SUCCESS;
    }
}
