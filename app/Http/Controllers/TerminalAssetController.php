<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TerminalAssetController extends Controller
{
    public function data(): BinaryFileResponse
    {
        return $this->serve(storage_path('app/terminal/avenir-terminal-data.js'), 'text/javascript');
    }

    public function engine(): BinaryFileResponse
    {
        return $this->serve(resource_path('js/terminal/avenir-terminal-engine.js'), 'text/javascript');
    }

    public function ticker(string $code): BinaryFileResponse
    {
        return $this->serve(storage_path('app/terminal/terminal-data/'.$code.'.json'), 'application/json');
    }

    private function serve(string $path, string $type): BinaryFileResponse
    {
        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        if (DIRECTORY_SEPARATOR === '\\' && preg_match('/^[a-z]:\\\\/', $normalized)) {
            $normalized = strtoupper($normalized[0]).substr($normalized, 1);
        }
        abort_unless(!is_link($normalized) && is_file($normalized) && realpath($normalized) === $normalized, 404);

        return response()->file($normalized, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}