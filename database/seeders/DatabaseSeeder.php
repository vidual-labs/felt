<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

final class DatabaseSeeder extends Seeder
{
    /**
     * Creates the operator from FELT_ADMIN_* (if set). Demo data: `php artisan felt:demo`.
     */
    public function run(): void
    {
        Artisan::call('felt:user', ['--from-env' => true]);
    }
}
