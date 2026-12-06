<?php

require __DIR__ . '/vendor/autoload.php';

$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo 'جميع المستخدمين (بدون Global Scope):' . PHP_EOL;
$users = \App\Models\User::withoutGlobalScopes()->get();
foreach ($users as $user) {
    echo ' - ' . $user->email . ' | ' . $user->role . ' | company_id: ' . ($user->company_id ?: 'NULL') . PHP_EOL;
}

echo PHP_EOL . 'جميع الشركات:' . PHP_EOL;
$companies = \App\Models\Company::all();
foreach ($companies as $company) {
    echo ' - ' . $company->name . ' | ' . $company->slug . ' | id: ' . $company->id . PHP_EOL;
}

echo PHP_EOL . 'جميع المركبات (بدون Global Scope):' . PHP_EOL;
$vehicles = \App\Models\Vehicle::withoutGlobalScopes()->get();
foreach ($vehicles as $vehicle) {
    echo ' - ' . $vehicle->plate_number . ' | company_id: ' . ($vehicle->company_id ?: 'NULL') . PHP_EOL;
}
