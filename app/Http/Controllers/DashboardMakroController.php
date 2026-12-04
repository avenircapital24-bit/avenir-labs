<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardMakroController extends Controller
{
    public function domestik(): BinaryFileResponse
    {
        $path = resource_path('views/dashboard-makro/domestik.html');
        abort_unless(file_exists($path), 404);

        return response()->file($path, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    public function global(): BinaryFileResponse
    {
        $path = resource_path('views/dashboard-makro/global.html');
        abort_unless(file_exists($path), 404);

        return response()->file($path, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
