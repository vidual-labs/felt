<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('felt:reap-stuck')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('queue:prune-batches --hours=72 --unfinished=72')->daily();
Schedule::command('queue:prune-failed --hours=336')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
