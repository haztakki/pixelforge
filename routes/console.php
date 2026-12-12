<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('generations:reconcile')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('model:prune')
    ->daily();
