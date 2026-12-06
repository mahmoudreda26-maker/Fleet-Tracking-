<?php

use App\Console\Commands\CheckInactiveSessions;
use Illuminate\Support\Facades\Schedule;

Schedule::command('sessions:check-inactive')
    ->everyFiveMinutes();
