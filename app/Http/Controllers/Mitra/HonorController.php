<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Services\Honor\HonorMitra;
use App\Services\Honor\RekapHonor;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HonorController extends Controller
{
    /** Nilai, saldo, dan pencairan milik mitra yang sedang masuk */
    public function index(Request $request, HonorMitra $honor, RekapHonor $rekap)
    {
        if (! HonorMitra::aktif()) {
            return redirect()->route('mitra.dashboard');
        }
        $honor->selaraskan();

        return Inertia::render('Mitra/Honor', $rekap->untukMitra($request->user()->id));
    }
}
