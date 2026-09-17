<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the user to the Google authentication page.
     */
    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Obtain the user information from Google.
     */
    public function callback(Request $request): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
            
            // Periksa apakah email sudah ada
            $existingUser = User::where('email', $googleUser->email)->first();
            
            if ($existingUser) {
                // Update google_id jika belum terhubung
                if (!$existingUser->google_id) {
                    $existingUser->google_id = $googleUser->id;
                    $existingUser->save();
                }

                Auth::login($existingUser, true);
                $request->session()->regenerate();

                if ($existingUser->hasAnyRole(['admin', 'tim_internal'])) {
                    return redirect()->route('admin.dashboard')
                        ->with('success', 'Selamat datang kembali, ' . ($existingUser->name ?? 'Pengguna') . '!');
                }

                return redirect()->intended('/')
                    ->with('success', 'Selamat datang kembali, ' . ($existingUser->name ?? 'Pengguna') . '! Anda telah berhasil masuk via Google.');
            } else {
                // Buat user baru
                $nameParts = explode(' ', trim($googleUser->name), 2);
                $fname = $nameParts[0];
                $lname = isset($nameParts[1]) ? $nameParts[1] : '';

                $user = User::create([
                    'name' => $googleUser->name,
                    'email' => $googleUser->email,
                    'google_id' => $googleUser->id,
                    'password' => bcrypt(Str::random(16)),
                    'email_verified_at' => now(), // Email terverifikasi otomatis via Google
                ]);

                // Assign default role
                $user->assignRole('user');

                // Create profile
                \Illuminate\Support\Facades\DB::table('user_profiles')->insert([
                    'user_id' => $user->id,
                    'first_name' => $fname,
                    'last_name' => $lname,
                    'is_subscriber' => false,
                    'subscription_ends_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                Auth::login($user, true);
                $request->session()->regenerate();

                if ($user->hasAnyRole(['admin', 'tim_internal'])) {
                    return redirect()->route('admin.dashboard')
                        ->with('success', 'Selamat datang, ' . ($user->name ?? 'Pengguna') . '!');
                }

                return redirect()->intended('/')
                    ->with('success', 'Selamat datang, ' . ($user->name ?? 'Pengguna') . '! Akun Anda berhasil terdaftar melalui Google.');
            }

        } catch (\Exception $e) {
            return redirect()->route('login')->with('error', 'Gagal login menggunakan Google.');
        }
    }
}
