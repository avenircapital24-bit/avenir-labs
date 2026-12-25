<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;

class MitraController extends Controller
{
    public function index(Request $request)
    {
        $query = DB::table('partners')
            ->leftJoin('users', 'partners.user_id', '=', 'users.id')
            ->leftJoin('user_profiles', 'users.id', '=', 'user_profiles.user_id')
            ->select(
                'partners.*',
                'users.name',
                'users.email',
                'user_profiles.phone_number',
                'user_profiles.position',
                'user_profiles.avatar_url'
            )
            ->orderBy('partners.created_at', 'desc');

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('users.name', 'like', '%' . $search . '%')
                  ->orWhere('users.email', 'like', '%' . $search . '%')
                  ->orWhere('user_profiles.phone_number', 'like', '%' . $search . '%');
            });
        }

        $mitra = $query->paginate(10)->withQueryString();

        return Inertia::render('Admin/Mitra/Index', [
            'mitra' => $mitra,
            'filters' => $request->only('search')
        ]);
    }

    public function approve($id)
    {
        $partner = Partner::findOrFail($id);
        DB::transaction(function () use ($partner) {
            // Masa dicabutnya disimpan, supaya tayangan di masa itu tetap tidak dihitung sesudah aktif lagi
            if ($partner->revoked_at) {
                DB::table('partner_access_gaps')->insert(['user_id' => $partner->user_id, 'revoked_at' => $partner->revoked_at, 'restored_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
            $partner->forceFill(['is_verified' => true, 'revoked_at' => null])->save();
        });
        
        // Assign role 'mitra' ke user & set default position jika belum ada
        if ($partner->user && !$partner->user->hasRole('mitra')) {
            $partner->user->assignRole('mitra');
        }
        
        if ($partner->user_id) {
            $profile = DB::table('user_profiles')->where('user_id', $partner->user_id)->first();
            if (!$profile || empty($profile->position)) {
                DB::table('user_profiles')->updateOrInsert(
                    ['user_id' => $partner->user_id],
                    ['position' => 'Research Partner', 'updated_at' => now()]
                );
            }
        }

        return redirect()->back()->with('success', 'Mitra berhasil diverifikasi & akses premium Pro diaktifkan!');
    }

    public function revoke($id)
    {
        $partner = Partner::findOrFail($id);
        // Honor bulan ini tetap dihitung sampai tanggal dicabut
        $partner->forceFill(['is_verified' => false, 'revoked_at' => now()])->save();

        return redirect()->back()->with('success', 'Akses premium Mitra berhasil dicabut!');
    }

    public function update(Request $request, $id)
    {
        $partner = Partner::findOrFail($id);
        
        $validated = $request->validate([
            'certification' => 'required|string|max:255',
            'specializations' => 'required|string|max:255',
            'portfolio_link' => 'nullable|url|max:255',
            'bank_name' => 'required|string|max:255',
            'bank_account_number' => 'required|string|max:255',
            'bank_account_name' => 'required|string|max:255',
            'phone_number' => 'nullable|string|max:20',
            'position' => 'nullable|string|max:255',
        ]);

        $partner->update([
            'certification' => $validated['certification'],
            'specializations' => array_map('trim', explode(',', $validated['specializations'])),
            'portfolio_link' => $validated['portfolio_link'],
            'bank_name' => $validated['bank_name'],
            'bank_account_number' => $validated['bank_account_number'],
            'bank_account_name' => $validated['bank_account_name'],
        ]);

        $profileData = ['updated_at' => now()];
        if (array_key_exists('phone_number', $validated)) {
            $profileData['phone_number'] = $validated['phone_number'];
        }
        if (array_key_exists('position', $validated)) {
            $profileData['position'] = $validated['position'];
        }

        DB::table('user_profiles')->updateOrInsert(
            ['user_id' => $partner->user_id],
            $profileData
        );

        return redirect()->back()->with('success', 'Data mitra berhasil diperbarui!');
    }

    public function destroy($id)
    {
        $partner = Partner::findOrFail($id);
        $partner->delete();

        return redirect()->back()->with('success', 'Mitra berhasil dihapus!');
    }
}
