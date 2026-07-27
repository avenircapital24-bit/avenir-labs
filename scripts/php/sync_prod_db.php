<?php

require __DIR__ . '/../../vendor/autoload.php';
$app = require_once __DIR__ . '/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$path = base_path('prd-testing/prd/desk-brief/revisi27726/databasepanel4');
if (!file_exists($path)) {
    echo "Path not found: $path\n";
    exit(1);
}

$fmFile = fopen($path . '/avenir_foreign_flow_momentum_v2_output.csv', 'r');
$header = fgetcsv($fmFile);
$fmData = [];
while (($row = fgetcsv($fmFile)) !== false) {
    $data = array_combine($header, $row);
    $fmData[$data['date']] = $data;
}
fclose($fmFile);

$msFile = fopen($path . '/market_stress_jan2025_to_27jul.csv', 'r');
$header = fgetcsv($msFile);
$msData = [];
while (($row = fgetcsv($msFile)) !== false) {
    $data = array_combine($header, $row);
    $msData[$data['date']] = $data;
}
fclose($msFile);

$rfFile = fopen($path . '/regime_scores-3.csv', 'r');
$header = fgetcsv($rfFile);
$rfData = [];
while (($row = fgetcsv($rfFile)) !== false) {
    $data = array_combine($header, $row);
    $rfData[$data['date']] = $data;
}
fclose($rfFile);

$count = 0;
foreach ($fmData as $date => $fm) {
    $ms = $msData[$date] ?? [];
    $rf = $rfData[$date] ?? [];

    $score = isset($rf['regime_score']) ? (float)$rf['regime_score'] : 50.3;
    $label = $rf['regime_label'] ?? 'Defensive Neutral';

    $flowMom = $fm['flow_momentum_v2_score'] !== '' ? (float)$fm['flow_momentum_v2_score'] : null;
    $flowExh = $fm['flow_exhaustion_score'] !== '' ? (float)$fm['flow_exhaustion_score'] : null;
    $revProb = $fm['reversal_probability'] !== '' ? (float)$fm['reversal_probability'] : null;

    $stressComp = isset($ms['market_stress_composite']) && $ms['market_stress_composite'] !== '' ? (float)$ms['market_stress_composite'] : null;
    $macroStr = isset($ms['macro_stress']) && $ms['macro_stress'] !== '' ? (float)$ms['macro_stress'] : null;
    $flowIntStr = isset($ms['flow_internal_stress']) && $ms['flow_internal_stress'] !== '' ? (float)$ms['flow_internal_stress'] : null;

    \App\Models\MarketStanceDaily::updateOrCreate(
        ['date' => $date],
        [
            'score' => $score,
            'label' => $label,
            'flow_momentum_v2_score' => $flowMom,
            'flow_exhaustion_score' => $flowExh,
            'reversal_probability' => $revProb,
            'market_stress_composite' => $stressComp,
            'macro_stress' => $macroStr,
            'flow_internal_stress' => $flowIntStr,
        ]
    );
    $count++;
}

echo "Successfully updated {$count} records in production DB!\n";
