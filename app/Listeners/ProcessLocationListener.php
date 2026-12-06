<?php

namespace App\Listeners;

use App\Events\LocationUpdated;
use App\Jobs\ProcessLocationJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class ProcessLocationListener
{
    public function __construct()
    {
        //
    }

    public function handle(LocationUpdated $event): void
    {
        ProcessLocationJob::dispatch($event->locationId, $event->companyId);
    }
}
