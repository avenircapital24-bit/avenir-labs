<?php

require __DIR__ . '/../../vendor/autoload.php';
$app = require_once __DIR__ . '/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$latestBrief = \App\Models\DeskBrief::where('status', 'published')->orderBy('date', 'desc')->first();
echo "Latest Brief Date: " . ($latestBrief ? $latestBrief->date : 'NULL') . "\n";

$date = $latestBrief ? $latestBrief->date->toDateString() : today()->toDateString();
echo "Query Date: $date\n";

$maxStance = \App\Models\MarketStanceDaily::max('date');
echo "Max MarketStanceDaily Date: $maxStance\n";

$scores = \App\Models\MarketStanceDaily::where('date', '>=', '2020-01-01')
    ->where('date', '<=', $date)
    ->orderBy('date', 'asc')
    ->get();
echo "Total scores matching <= $date: " . $scores->count() . "\n";

$allScores = \App\Models\MarketStanceDaily::where('date', '>=', '2020-01-01')
    ->orderBy('date', 'asc')
    ->get();
echo "Total all scores in DB: " . $allScores->count() . "\n";

if ($allScores->count() > 0) {
    $last = $allScores->last();
    echo "Last score in DB -> date: {$last->date}, score: {$last->score}, flow_mom: {$last->flow_momentum_v2_score}, stress: {$last->market_stress_composite}\n";
}
