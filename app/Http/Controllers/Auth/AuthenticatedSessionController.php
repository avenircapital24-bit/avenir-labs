<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        $intendedUrl = (string) $request->session()->get('url.intended', '');
        $intendedPath = (string) (parse_url($intendedUrl, PHP_URL_PATH) ?? '');

        $packagesUrl = route('langganan') . '#paket';
        $intendedContext = null;

        if (str_starts_with($intendedPath, '/avenir-terminal') || str_starts_with($intendedPath, '/desk-brief/terminal')) {
            $intendedContext = [
                'target' => 'terminal',
                'title' => 'Masuk ke Avenir Terminal',
                'subtitle' => 'Masuk untuk membuka Avenir Terminal. Memerlukan akun aktif dengan akses Terminal (Trial atau Berlangganan).',
                'packages_url' => $packagesUrl,
            ];
        } elseif (str_starts_with($intendedPath, '/desk-brief/watchlist') || str_starts_with($intendedPath, '/watchlist')) {
            $intendedContext = [
                'target' => 'watchlist',
                'title' => 'Masuk ke Watchlist',
                'subtitle' => 'Masuk untuk membuka Watchlist. Akses Watchlist ikut dalam paket Desk Brief, Terminal & Ownership (Trial atau Berlangganan).',
                'packages_url' => $packagesUrl,
            ];
        } elseif (str_starts_with($intendedPath, '/desk-brief/ownership')) {
            $intendedContext = [
                'target' => 'ownership',
                'title' => 'Masuk ke Ownership Intel',
                'subtitle' => 'Masuk untuk membuka Ownership Intelligence. Memerlukan akun aktif dengan akses Ownership (Trial atau Berlangganan).',
                'packages_url' => $packagesUrl,
            ];
        } elseif (str_starts_with($intendedPath, '/desk-brief')) {
            $intendedContext = [
                'target' => 'desk-brief',
                'title' => 'Masuk ke Desk Brief',
                'subtitle' => 'Masuk untuk membuka Desk Brief. Memerlukan akun aktif dengan akses Desk Brief (Trial atau Berlangganan).',
                'packages_url' => $packagesUrl,
            ];
        }

        return Inertia::render('V2/Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'intendedContext' => $intendedContext,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Redirect to 2FA challenge page
        return redirect()->route('2fa.challenge');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
