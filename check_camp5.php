<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$camp = \App\Models\Campaign::find(5);
if ($camp) {
    echo "Campaign 5: {$camp->name} ({$camp->status})\n";
    echo "Steps: " . $camp->steps()->count() . "\n";
    echo "Recipients: " . $camp->recipients()->count() . "\n";
    echo "PersonalizationDrafts: " . \App\Models\PersonalizationDraft::where('campaign_id', 5)->count() . "\n";
} else {
    echo "Campaign 5 not found.\n";
}
