<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$service = $app->make(\App\Services\SectorsApiService::class);
$data = $service->getFinancials('ACES');
echo json_encode($data);
