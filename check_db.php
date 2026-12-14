<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "Default DB: " . config('database.default') . PHP_EOL;
echo "DB Name: " . config('database.connections.' . config('database.default') . '.database') . PHP_EOL;
echo "User count: " . \App\Models\User::count() . PHP_EOL;
echo "Contact count: " . \App\Models\Contact::count() . PHP_EOL;
echo "Campaign count: " . \App\Models\Campaign::count() . PHP_EOL;
echo "PersonalizationDraft count: " . \App\Models\PersonalizationDraft::count() . PHP_EOL;
