<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Research;
use App\Models\Article;
use App\Models\Partner;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Services\ImageService; //Convert image to webp
use App\Services\Mitra\MitraEvaluationService;

class MitraController extends Controller
{
    public function dashboard(MitraEvaluationService $mitraEvaluationService)
    {
        $currentMonth = now()->month;
        $currentYear = now()->year;

        /** @var \App\Models\User $user */
        $user = Auth::user()->load('partner');
        
        try {
            $researches = Research::where('author_id', $user->id)
                ->withCount(['likes', 'comments', 'shares'])
                ->orderBy('created_at', 'desc')->get();
        } catch (\Exception $e) {
            $researches = [];
        }
        
        try {
            $articles = Article::where('user_id', $user->id)
                ->withCount(['likes', 'comments', 'shares'])
                ->orderBy('created_at', 'desc')->get();
        } catch (\Exception $e) {
            $articles = [];
        }
        
        $partnerProfile = \App\Models\PartnerProfile::where('user_id', $user->id)->first();
        $qcIncome = $user->partner
            ? $mitraEvaluationService->incomeSummary($user->partner)
            : ['monthly_income' => 0, 'cumulative_income' => 0];
        $honorEligibility = $user->partner
            ? $mitraEvaluationService->honorEligibility($user->partner)
            : null;
        
        $monthlyIncome = 0;
        $cumulativeIncome = 0;

        if ($partnerProfile) {
            $monthlyIncome = $partnerProfile->payouts()
                ->whereHas('period', function($q) use ($currentMonth, $currentYear) {
                    $q->whereYear('period_month', $currentYear)
                      ->whereMonth('period_month', $currentMonth);
                })
                ->sum('payout_amount');
            
            $cumulativeIncome = $partnerProfile->payouts()->sum('payout_amount');
        }

        return Inertia::render('Mitra/Dashboard', [
            'researches' => $researches,
            'articles' => $articles,
            'monthlyIncome' => $monthlyIncome,
            'cumulativeIncome' => $cumulativeIncome,
            'monthlyQcHonor' => $qcIncome['monthly_income'],
            'cumulativeQcHonor' => $qcIncome['cumulative_income'],
            'honorEligibility' => $honorEligibility,
            'currentPeriod' => now()->format('F Y')
        ]);
    }


    public function profile()
    {
            /** @var \App\Models\User $user */
        $user = Auth::user()->load('partner');
        return Inertia::render('Mitra/Profile', [
            'user' => $user,
            'partner' => $user->partner?->makeVisible(Partner::BANK_FIELDS),
        ]);
    }

    public function create()
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if ($user->hasAnyRole(['admin', 'tim_internal'])) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->partner) {
            if ($user->partner->is_verified) {
                return redirect()->route('mitra.dashboard');
            }
            return redirect('/profile')->with('info', 'Anda sudah melakukan pengajuan pendaftaran mitra.');
        }
        return Inertia::render('V2/Mitra/Register');
    }

    public function store(Request $request)
    {
        if (Auth::user()->hasAnyRole(['admin', 'tim_internal'])) {
            return redirect()->route('admin.dashboard');
        }

        if (Auth::user()->partner) {
            return redirect('/profile')->with('info', 'Anda sudah melakukan pengajuan pendaftaran mitra.');
        }

        $rules = [
            'certification' => 'required|string|max:255',
            'certification_pdf' => 'required|file|mimes:pdf|max:5120',
            'specializations' => 'required|string|max:255',
            'portfolio_link' => 'required|url|max:255',
            'portfolio_pdf' => 'required|file|mimes:pdf|max:10240',
            'bank_name' => 'required|string|max:255',
            'bank_account_number' => 'required|string|max:255',
            'bank_account_name' => 'required|string|max:255',
            'profile_photo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            \Illuminate\Support\Facades\DB::beginTransaction();

            $userId = Auth::id();
            
            $portfolioPdfPath = null;
            if ($request->hasFile('portfolio_pdf')) {
                $portfolioPdfPath = $request->file('portfolio_pdf')->store('portfolios', 'public');
            }
            
            $certificationPdfPath = null;
                if ($request->hasFile('certification_pdf')) {
                    $certificationPdfPath = $request->file('certification_pdf')->store('certifications', 'local');
                }

            if ($request->hasFile('profile_photo')) {
                $user = Auth::user();
                if ($user->profile_photo_path) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($user->profile_photo_path);
                }
                $path = ImageService::uploadAsWebP($request->file('profile_photo'), 'profile-photos', 85, 400);
                $user->profile_photo_path = $path;
                $user->save();
            }

            // Create/update partner request
            Partner::updateOrCreate(
                ['user_id' => $userId],
                [
                    'certification' => $request->certification,
                    'certification_pdf' => $certificationPdfPath,
                    'specializations' => array_map('trim', explode(',', $request->specializations)),
                    'portfolio_link' => $request->portfolio_link,
                    'portfolio_pdf' => $portfolioPdfPath,
                    'bank_name' => $request->bank_name,
                    'bank_account_number' => $request->bank_account_number,
                    'bank_account_name' => $request->bank_account_name,
                    'is_verified' => false,
                ]
            );

            \Illuminate\Support\Facades\DB::commit();

            return redirect('/')->with('success', 'Pendaftaran berhasil dikirim! Silakan tunggu verifikasi dari tim kami. Anda akan dihubungi jika disetujui.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Mitra Registration Error: ' . $e->getMessage());
            return redirect()->back()->withErrors(['error' => 'Terjadi kesalahan sistem: ' . $e->getMessage()])->withInput();
        }
    }
}
