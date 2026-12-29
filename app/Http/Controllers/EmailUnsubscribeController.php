<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmailUnsubscribeController extends Controller
{
    public function handle(Request $request)
    {
        if (!$request->hasValidSignature()) {
            abort(403, 'Tautan berhenti berlangganan tidak valid atau sudah kedaluwarsa.');
        }

        $email = strtolower(trim((string) $request->query('email', $request->input('email', ''))));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            abort(400, 'Alamat email tidak valid.');
        }

        $now = now();

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'email_unsubscribed')) {
            $updates = [
                'email_unsubscribed' => true,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn('users', 'unsubscribed_at')) {
                $updates['unsubscribed_at'] = $now;
            }
            if (Schema::hasColumn('users', 'marketing_opt_in')) {
                $updates['marketing_opt_in'] = false;
            }
            DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->update($updates);
        }

        if (Schema::hasTable('email_suppressions')) {
            DB::table('email_suppressions')->updateOrInsert(
                ['email' => $email],
                [
                    'reason' => 'stop',
                    'source' => 'link',
                    'suppressed_at' => $now,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        if ($request->isMethod('post') || $request->expectsJson()) {
            return response()->json([
                'status' => 'unsubscribed',
                'email' => $email,
                'message' => 'Anda telah berhenti menerima email marketing dari Avenir Research (STOP).',
            ]);
        }

        $safeEmail = e($email);
        return response(
            '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Berhenti Berlangganan | Avenir Research</title>'
            . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#08110D;color:#ECF3EE;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}'
            . '.card{max-width:480px;background:#0F1E17;border:1px solid #1E3A2D;border-radius:12px;padding:28px;text-align:center;}'
            . 'h1{font-size:20px;margin:0 0 12px;color:#4ADE80;}p{font-size:14px;line-height:1.6;color:#CBD5E1;margin:0 0 16px;}'
            . 'a{color:#4ADE80;text-decoration:none;font-weight:600;}</style></head>'
            . '<body><div class="card"><h1>Berhenti Berlangganan Berhasil (STOP)</h1>'
            . "<p>Alamat email <strong>{$safeEmail}</strong> telah dikeluarkan dari daftar pengiriman email marketing Avenir Research.</p>"
            . '<p><a href="https://researchavenir.com/">Kembali ke Avenir Research</a></p></div></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8']
        );
    }
}
