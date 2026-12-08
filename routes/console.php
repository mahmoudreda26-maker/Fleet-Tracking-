<?php

use App\Console\Commands\CheckInactiveSessions;
use App\Console\Commands\ProcessPendingLocations;
use Illuminate\Support\Facades\Schedule;

Schedule::command('sessions:check-inactive')
    ->everyFiveMinutes();

Schedule::command('locations:process-pending')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('vehicles:check-connectivity')
    ->everyFiveMinutes()
    ->withoutOverlapping();
