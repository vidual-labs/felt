<?php

use App\Providers\AppServiceProvider;
use App\Providers\ConnectorServiceProvider;
use App\Providers\LlmServiceProvider;

return [
    AppServiceProvider::class,
    ConnectorServiceProvider::class,
    LlmServiceProvider::class,
];
