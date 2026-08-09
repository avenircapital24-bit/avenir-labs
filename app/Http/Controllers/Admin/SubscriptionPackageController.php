<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPackage;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SubscriptionPackageController extends Controller
{
    /**
     * Display a listing of the packages.
     */
    public function index()
    {
        $packages = SubscriptionPackage::all()->map(function ($pkg) {
            return [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'price' => $pkg->price,
                'active_price' => $pkg->active_price,
                'has_active_discount' => $pkg->has_active_discount,
                'discount_percent' => $pkg->discount_percent,
                'discount_end_at' => $pkg->discount_end_at ? $pkg->discount_end_at->format('Y-m-d\TH:i') : null,
                'duration_days' => $pkg->duration_days,
                'is_active' => $pkg->is_active,
                'badge' => $pkg->badge,
                'save_text' => $pkg->save_text,
            ];
        });

        return Inertia::render('Admin/Packages/Index', [
            'packages' => $packages,
        ]);
    }

    /**
     * Update the specified package in storage.
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|integer|min:0',
            'discount_percent' => 'required|integer|min:0|max:100',
            'discount_end_at' => 'nullable|date',
            'duration_days' => 'required|integer|min:1',
            'is_active' => 'required|boolean',
        ]);

        $package = SubscriptionPackage::findOrFail($id);

        $package->name = $request->name;
        $package->price = $request->price;
        $package->discount_percent = $request->discount_percent;
        $package->discount_end_at = $request->discount_end_at;
        $package->duration_days = $request->duration_days;
        $package->is_active = $request->is_active;

        // Auto update per_month_text
        if ($package->duration_days > 31) {
            $months = (int) round($package->duration_days / 30.4167);
            if ($months <= 0) $months = 12;
            $monthlyCost = (int) round($package->active_price / $months);
            $package->per_month_text = '≈ Rp ' . number_format($monthlyCost, 0, ',', '.') . ' / bulan';
        } else {
            $package->per_month_text = null;
        }

        $package->save();

        return redirect()->route('admin.packages.index')->with('success', 'Paket langganan berhasil diperbarui.');
    }
}
