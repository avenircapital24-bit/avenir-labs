<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Partner;
use App\Models\MitraEvaluation;
use App\Models\MitraEvaluationBatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use App\Services\Mitra\MitraEvaluationService;
use App\Support\Pdf\RoundedFpdf;
use Carbon\Carbon;

class MitraController extends Controller
{
    public function index(Request $request)
    {
        $partnerRows = DB::table('partners')
            ->leftJoin('users', 'partners.user_id', '=', 'users.id')
            ->leftJoin('user_profiles', 'users.id', '=', 'user_profiles.user_id')
            ->select([
                'partners.id',
                'partners.user_id',
                'partners.certification',
                'partners.specializations',
                'partners.portfolio_link',
                'partners.bank_name',
                'partners.bank_account_number',
                'partners.bank_account_name',
                'partners.is_verified',
                'partners.created_at',
                'partners.updated_at',
                'users.name',
                'users.email',
                'user_profiles.phone_number',
                'user_profiles.position',
                'user_profiles.avatar_url',
                DB::raw('0 as is_unprovisioned'),
            ]);

        $unprovisionedRows = DB::table('users')
            ->leftJoin('user_profiles', 'users.id', '=', 'user_profiles.user_id')
            ->whereIn('users.id', User::role('mitra')->select('users.id'))
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('partners')
                    ->whereColumn('partners.user_id', 'users.id');
            })
            ->select([
                DB::raw('NULL as id'),
                'users.id as user_id',
                DB::raw('NULL as certification'),
                DB::raw('NULL as specializations'),
                DB::raw('NULL as portfolio_link'),
                DB::raw('NULL as bank_name'),
                DB::raw('NULL as bank_account_number'),
                DB::raw('NULL as bank_account_name'),
                DB::raw('0 as is_verified'),
                'users.created_at as created_at',
                'users.updated_at as updated_at',
                'users.name',
                'users.email',
                'user_profiles.phone_number',
                'user_profiles.position',
                'user_profiles.avatar_url',
                DB::raw('1 as is_unprovisioned'),
            ]);

        $query = DB::query()->fromSub(
            $partnerRows->unionAll($unprovisionedRows),
            'mitra_rows'
        );

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%')
                    ->orWhere('phone_number', 'like', '%' . $search . '%');
            });
        }

        $mitra = $query
            ->orderByDesc('created_at')
            ->orderBy('email')
            ->paginate(10)
            ->withQueryString();
        $userIds = $mitra->getCollection()->pluck('user_id')->filter()->unique()->all();
        $rolesByUserId = User::whereIn('id', $userIds)->get()->mapWithKeys(function (User $user) {
            return [$user->id => $user->getRoleNames()];
        });
        $mitra->getCollection()->transform(function ($partner) use ($rolesByUserId) {
            $partner->roles = $rolesByUserId->get($partner->user_id, collect());
            $partner->is_verified = (bool) $partner->is_verified;
            $partner->is_unprovisioned = (bool) $partner->is_unprovisioned;
            return $partner;
        });

        return Inertia::render('Admin/Mitra/Index', [
            'mitra' => $mitra,
            'availableRoles' => Role::orderBy('name')->pluck('name'),
            'eligibleMitraUsers' => User::role('mitra')
                ->whereDoesntHave('partner')
                ->orderBy('email')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ])
                ->values(),
            'filters' => $request->only('search')
        ]);
    }

    public function provision(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'certification' => 'required|string|max:255',
            'specializations' => 'required|string|max:255',
            'portfolio_link' => 'nullable|url|max:255',
            'bank_name' => 'required|string|max:255',
            'bank_account_number' => 'required|string|max:255',
            'bank_account_name' => 'required|string|max:255',
            'phone_number' => 'nullable|string|max:20',
            'position' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($validated) {
            $user = User::role('mitra')
                ->whereDoesntHave('partner')
                ->lockForUpdate()
                ->find($validated['user_id']);

            if (!$user) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'user_id' => 'Akun harus memiliki role mitra dan belum memiliki data partner.',
                ]);
            }

            Partner::create([
                'user_id' => $user->id,
                'certification' => $validated['certification'],
                'specializations' => array_map('trim', explode(',', $validated['specializations'])),
                'portfolio_link' => $validated['portfolio_link'] ?? null,
                'bank_name' => $validated['bank_name'],
                'bank_account_number' => $validated['bank_account_number'],
                'bank_account_name' => $validated['bank_account_name'],
                'is_verified' => false,
            ]);

            $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();
            $profileData = ['updated_at' => now()];

            if (!$profile || empty($profile->position)) {
                $profileData['position'] = $validated['position'] ?? 'Research Partner';
            }
            if (!empty($validated['phone_number'])) {
                $profileData['phone_number'] = $validated['phone_number'];
            }

            DB::table('user_profiles')->updateOrInsert(
                ['user_id' => $user->id],
                $profileData
            );
        });

        return redirect()->back()->with('success', 'Data partner berhasil dibuat dengan status pending. Verifikasi tetap harus dilakukan terpisah.');
    }

    public function approve($id)
    {
        $partner = Partner::findOrFail($id);
        $partner->update(['is_verified' => true]);
        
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
        $partner->update(['is_verified' => false]);

        return redirect()->back()->with('success', 'Akses premium Mitra berhasil dicabut!');
    }

    public function statistics(Request $request, $id, MitraEvaluationService $service)
    {
        $partner = Partner::with('user')->findOrFail($id);
        $data = $service->dashboard(
            $partner,
            $request->query('from'),
            $request->query('to')
        );

        return Inertia::render('Admin/Mitra/Statistics', $data);
    }

    public function storePayout(Request $request, $id, MitraEvaluationService $service)
    {
        $data = $request->validate([
            'transfer_reference' => 'required|string|max:255',
            'proof' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $partner = Partner::findOrFail($id);
        $proofPath = $request->file('proof')->store('mitra-payout-proofs', 'local');

        if (! $proofPath) {
            return redirect()->back()->withErrors([
                'proof' => 'Bukti transfer gagal disimpan. Silakan coba kembali.',
            ]);
        }

        try {
            $service->createPaidBatch(
                $partner,
                $data['transfer_reference'],
                $proofPath,
                (string) $request->user()->getKey()
            );
        } catch (\Throwable $exception) {
            if (! Storage::disk('local')->delete($proofPath)) {
                Log::warning('Gagal membersihkan bukti payout mitra setelah transaksi gagal.', [
                    'path' => $proofPath,
                    'partner_id' => $partner->id,
                ]);
            }

            throw $exception;
        }

        return redirect()->back()->with('success', 'Pencairan honor mitra berhasil dicatat sebagai sudah dibayar.');
    }

    public function downloadPayoutProof($batchId)
    {
        $batch = MitraEvaluationBatch::findOrFail($batchId);

        abort_unless(
            $batch->proof_url && Storage::disk('local')->exists($batch->proof_url),
            404
        );

        return Storage::disk('local')->download($batch->proof_url);
    }

    public function exportPdf(Request $request, $id, MitraEvaluationService $service)
    {
        $partner = Partner::with('user')->findOrFail($id);
        $data = $service->dashboard(
            $partner,
            $request->query('from'),
            $request->query('to')
        );

        $mitra = $data['mitra'];
        $summary = $data['summary'];
        $honorEligibility = $summary['honor_eligibility'] ?? null;
        $works = collect($data['works']);

        $periodFrom = !empty($data['period']['from'])
            ? Carbon::parse($data['period']['from'])->locale('id')
            : null;
        $periodTo = !empty($data['period']['to'])
            ? Carbon::parse($data['period']['to'])->locale('id')
            : null;

        if (!$periodFrom && !$periodTo) {
            $periodLabel = now()->locale('id')->translatedFormat('j F Y');
        } elseif ($periodFrom && $periodTo) {
            if ($periodFrom->isSameDay($periodTo)) {
                $periodLabel = $periodFrom->translatedFormat('j F Y');
            } elseif ($periodFrom->isSameYear($periodTo)) {
                $periodLabel = $periodFrom->translatedFormat('j F')
                    . ' - ' . $periodTo->translatedFormat('j F Y');
            } else {
                $periodLabel = $periodFrom->translatedFormat('j F Y')
                    . ' - ' . $periodTo->translatedFormat('j F Y');
            }
        } elseif ($periodFrom) {
            $periodLabel = $periodFrom->translatedFormat('j F Y') . ' - Sekarang';
        } else {
            $periodLabel = 'Awal - ' . $periodTo->translatedFormat('j F Y');
        }

        $issuedCarbon = !empty($summary['issued_at'])
            ? Carbon::parse($summary['issued_at'])->locale('id')
            : now()->locale('id');
        $issuedDate = $issuedCarbon->translatedFormat('j F Y');
        $issuedMonthYear = $issuedCarbon->translatedFormat('F Y');

        $targetCount = (int) ($summary['target_works'] ?? $summary['published_works'] ?? 10);
        $publishedCount = (int) ($summary['published_works'] ?? $works->count());
        $avgScore = $summary['average_score'] !== null
            ? number_format((float) $summary['average_score'], 1, ',', '.') . '/100'
            : '-';
        $avgScorePlain = $summary['average_score'] !== null
            ? number_format((float) $summary['average_score'], 1, ',', '.')
            : '-';
        $honorAmount = 'Rp' . number_format((int) ($summary['recommended_honor'] ?? $summary['approved_honor'] ?? 0), 0, ',', '.');
        $thresholdText = $summary['threshold_status'] ?? 'Ambang publikasi terpenuhi';
        $categoryText = $summary['category_label'] ?? $mitra['category'] ?? 'Analytical Article';
        $payoutScheme = $summary['payout_scheme'] ?? 'Satu kali pencairan';

        $pdf = new RoundedFpdf('P', 'mm', 'A4');
        $pdf->SetMargins(14, 14, 14);
        $pdf->SetAutoPageBreak(true, 14);
        $pdf->AddPage();

        // Header: Logo di kiri, Bulan & Tahun pembuatan berkas sejajar di kanan, lalu garis bawah
        $headerX = 14;
        $headerY = 14;
        $contentWidth = 182; // 210mm (A4) - 28mm (margin kiri-kanan)
        $logoPath = public_path('images/logo.png');
        $logoHeight = 12;

        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, $headerX, $headerY, 0, $logoHeight);
        } else {
            $pdf->SetXY($headerX, $headerY + 2);
            $pdf->SetFont('Helvetica', 'B', 13);
            $pdf->SetTextColor(15, 23, 42);
            $pdf->Cell(50, 7, $this->pdfText('AVENIR'), 0, 0, 'L');
        }

        // Bulan & Tahun pembuatan berkas sejajar dengan logo di sisi kanan (Warna #fafafa)
        $pdf->SetXY($headerX, $headerY + 2.5);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->SetTextColor(250, 250, 250); 
        $pdf->Cell($contentWidth, 7, $this->pdfText($issuedMonthYear), 0, 1, 'R');

        // Garis horizontal di bawah header
        $lineY = $headerY + $logoHeight + 3;
        $pdf->SetDrawColor(203, 213, 225);
        $pdf->SetLineWidth(0.4);
        $pdf->Line($headerX, $lineY, $headerX + $contentWidth, $lineY);
        $pdf->SetLineWidth(0.2);

        // Posisi mulai konten setelah garis header
        $pdf->SetXY($headerX, $lineY + 4);

        // Judul Dokumen, Nama Mitra & Periode Publikasi
        $pdf->SetFont('Helvetica', 'B', 18);
        $pdf->SetTextColor(24, 57, 45); // #18392d
        $pdf->Cell(0, 9, $this->pdfText('Evaluasi & Honorarium'), 0, 1, 'L');

        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Cell(0, 6, $this->pdfText($mitra['name']), 0, 1, 'L');

        $pdf->SetFont('Helvetica', '', 9.5);
        $pdf->SetTextColor(71, 85, 105);
        $pdf->Cell(0, 5, $this->pdfText('Periode publikasi: ' . $periodLabel), 0, 1, 'L');

        if ($honorEligibility) {
            if ($honorEligibility['eligible']) {
                $pdf->SetFont('Helvetica', 'B', 9.5);
                $pdf->SetTextColor(4, 120, 87);
                $pdf->Cell(0, 5, $this->pdfText('Status syarat honor: Layak cair'), 0, 1, 'L');
            } else {
                $pdf->SetFont('Helvetica', 'B', 9.5);
                $pdf->SetTextColor(180, 83, 9);
                $pdf->Cell(0, 5, $this->pdfText('Status syarat honor: Belum memenuhi syarat'), 0, 1, 'L');
            }

            $pdf->SetFont('Helvetica', '', 8.5);
            $pdf->SetTextColor(100, 116, 139);
            $pdf->Cell(
                0,
                5,
                $this->pdfText(sprintf(
                    'Periode penilaian: %s | Riset bulan ini: %d | Artikel bulan ini: %d',
                    $honorEligibility['period_label'],
                    $honorEligibility['research_count'],
                    $honorEligibility['article_count']
                )),
                0,
                1,
                'L'
            );

            if (! $honorEligibility['eligible']) {
                $pdf->SetFont('Helvetica', '', 8.5);
                $pdf->SetTextColor(180, 83, 9);
                $pdf->Cell(
                    0,
                    5,
                    $this->pdfText('Honor yang sudah disetujui akan digabung ke periode berikutnya.'),
                    0,
                    1,
                    'L'
                );
            }
        }

        $pdf->Ln(3);

        // Baris 1 Summary (3 Kartu)
        $gap = 3;
        $cardW = ($contentWidth - ($gap * 2)) / 3;
        $cardH = 22;
        $startX = $pdf->GetX();
        $startY = $pdf->GetY();

        $honorEligibility = $service->honorEligibility($partner);

        $criteriaLabel = '-';

        if ($honorEligibility['eligible']) {
            if ($honorEligibility['criteria']['research_three']['passed']) {
                $criteriaLabel = '3 riset';
            } elseif ($honorEligibility['criteria']['article_ten']['passed']) {
                $criteriaLabel = '10 artikel';
            } elseif ($honorEligibility['criteria']['research_article_combo']['passed']) {
                $criteriaLabel = '2 riset + 6 artikel';
            }
        }

        $criteriaStatus = $honorEligibility['eligible']
            ? 'Ambang terpenuhi'
            : 'Ambang belum terpenuhi';

        $criteriaStatusColor = $honorEligibility['eligible']
            ? [24, 57, 45]
            : [180, 83, 9];

        // Warna angka kartu summary: #18392d
        $row1Cards = [
            [
                'label' => 'Kriteria terpenuhi',
                'value' => $criteriaLabel,
                'status' => $criteriaStatus,
                'status_color' => $criteriaStatusColor,
                'accent' => [24, 57, 45],
            ],
            [
                'label' => 'Rata-rata skor',
                'value' => $avgScore,
                'accent' => [24, 57, 45],
            ],
            [
                'label' => 'Rekomendasi honor',
                'value' => $honorAmount,
                'accent' => [24, 57, 45],
            ],
        ];

        foreach ($row1Cards as $i => $card) {
            $x = $startX + ($i * ($cardW + $gap));
            $pdf->SetXY($x, $startY);
            $pdf->SetDrawColor(203, 213, 225);
            $pdf->SetFillColor(241, 245, 242); // #f1f5f2
            $pdf->RoundedRect($x, $startY, $cardW, $cardH, 2, 'DF');

            $pdf->SetXY($x + 3, $startY + 3);
            $pdf->SetFont('Helvetica', '', 8);
            $pdf->SetTextColor(100, 116, 139);
            $pdf->Cell($cardW - 6, 4, $this->pdfText($card['label']), 0, 1, 'L');

            $pdf->SetXY($x + 3, $startY + 9);
            $pdf->SetFont('Helvetica', 'B', 13);
            $pdf->SetTextColor($card['accent'][0], $card['accent'][1], $card['accent'][2]);
            $pdf->Cell($cardW - 6, 7, $this->pdfText($card['value']), 0, 1, 'L');

            if (isset($card['status'])) {
                $pdf->SetXY($x + 3, $startY + 16);
                $pdf->SetFont('Helvetica', 'B', 7.5);
                $pdf->SetTextColor($card['status_color'][0], $card['status_color'][1], $card['status_color'][2]);
                $pdf->Cell($cardW - 6, 4, $this->pdfText($card['status']), 0, 1, 'L');
            }
        }

        $pdf->SetXY($startX, $startY + $cardH + 5);

        // Bagian Penilaian Artikel + Bobot
        $pdf->SetFont('Helvetica', 'B', 11);
        $pdf->SetTextColor(24, 57, 45); // #18392d
        $pdf->Cell(0, 6, $this->pdfText('Penilaian artikel'), 0, 1, 'L');

        $pdf->SetFont('Helvetica', '', 8.5);    
        $pdf->SetTextColor(100, 116, 139); // Dibiarkan abu-abu
        $pdf->Cell(0, 5, $this->pdfText('Akurasi 35% | Insight 25% | Originalitas 20% | Editorial 20%'), 0, 1, 'L');
        $pdf->Ln(2);

        // Header Tabel (Total lebar = 182mm: 12 + 88 + 24 + 22 + 36)
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->SetFillColor(24, 57, 45); // Header tabel: #18392d
        $pdf->SetTextColor(250, 250, 250); // Teks header tabel: #fafafa
        $pdf->SetDrawColor(203, 213, 225);
        // Border (parameter ke-4) diubah menjadi 0
        $pdf->Cell(12, 7.5, 'No.', 0, 0, 'C', true);
        $pdf->Cell(88, 7.5, $this->pdfText('Artikel'), 0, 0, 'L', true);
        $pdf->Cell(24, 7.5, $this->pdfText('Terbit'), 0, 0, 'C', true);
        $pdf->Cell(22, 7.5, 'Skor', 0, 0, 'C', true);
        $pdf->Cell(36, 7.5, 'Honorarium', 0, 1, 'R', true);

        // Isi Tabel Artikel
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->SetTextColor(24, 57, 45); // Semua teks & angka tabel #18392d
        foreach ($works as $index => $work) {
            // Zebra striping: #fafafa dan #f1f5f2
            $rowShade = $index % 2 === 0 ? [250, 250, 250] : [241, 245, 242];
            $pdf->SetFillColor($rowShade[0], $rowShade[1], $rowShade[2]);

            $published = !empty($work['published_at'])
                ? Carbon::parse($work['published_at'])->locale('id')->translatedFormat('j M')
                : '-';
            $score = $work['final_score'] !== null ? (string) $work['final_score'] : '-';
            $honor = 'Rp' . number_format((int) ($work['honor'] ?? 0), 0, ',', '.');

            $pdf->Cell(12, 7, (string) ($index + 1), 0, 0, 'C', true);
            $pdf->Cell(88, 7, $this->pdfText($this->truncate($work['title'], 52)), 0, 0, 'L', true);
            $pdf->Cell(24, 7, $this->pdfText($published), 0, 0, 'C', true);
            $pdf->Cell(22, 7, $this->pdfText($score), 0, 0, 'C', true);
            $pdf->Cell(36, 7, $this->pdfText($honor), 0, 1, 'R', true);
        }

        for ($index = $works->count(); $index < 3; $index++) {
            $rowShade = $index % 2 === 0 ? [250, 250, 250] : [241, 245, 242];
            $pdf->SetFillColor($rowShade[0], $rowShade[1], $rowShade[2]);

            $pdf->Cell(12, 7, '', 0, 0, 'C', true);
            $pdf->Cell(88, 7, '', 0, 0, 'L', true);
            $pdf->Cell(24, 7, '', 0, 0, 'C', true);
            $pdf->Cell(22, 7, '', 0, 0, 'C', true);
            $pdf->Cell(36, 7, '', 0, 1, 'R', true);
        }

        // Baris Total Tabel
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->SetFillColor(229, 238, 232); // #e5eee8
        $pdf->SetTextColor(24, 57, 45); // #18392d
        $pdf->Cell(124, 7.5, $this->pdfText('Total / ' . $publishedCount . ' artikel'), 0, 0, 'L', true);
        $pdf->Cell(22, 7.5, $this->pdfText($avgScorePlain), 0, 0, 'C', true);
        $pdf->Cell(36, 7.5, $this->pdfText($honorAmount), 0, 1, 'R', true);

        $pdf->Ln(4);

        // Evaluasi Editorial
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->SetTextColor(24, 57, 45); // #18392d
        $pdf->Cell(0, 6, $this->pdfText('Evaluasi editorial'), 0, 1, 'L');

        $editorialNote = $summary['editorial_notes']
            ?? collect($works)
                ->flatMap(fn ($w) => [$w['strength'] ?? null, $w['improvement'] ?? null])
                ->filter()
                ->implode(' ');

        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(24, 57, 45); // #18392d
        $pdf->MultiCell(0, 5, $this->pdfText($editorialNote ?: 'Belum ada catatan editor.'), 0, 'L');
        $pdf->Ln(2);
        $this->pdfSectionDivider($pdf, $headerX, $contentWidth);
        $pdf->Ln(4);

        // Target Pencairan & Catatan Kaki (*)
        $targetPayout = '-';
        $targetPayoutParam = $request->query('target_payout_date');

        if (!empty($targetPayoutParam)) {
            try {
                $targetPayout = Carbon::parse($targetPayoutParam)
                    ->locale('id')
                    ->translatedFormat('j F Y');
            } catch (\Throwable $e) {
                $targetPayout = '-';
            }
        }
        $payoutFootnote = $summary['payout_note']
            ?? (($honorEligibility && ! $honorEligibility['eligible'])
                ? '*Syarat pencairan belum terpenuhi. Honor yang sudah disetujui akan digabung ke periode berikutnya.'
                : '*Pembayaran setelah koreksi artikel BI Rate, persetujuan akhir, dan konfirmasi honor sebelumnya belum dibayar.');

        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell($contentWidth / 2, 6, $this->pdfText('Target pencairan'), 0, 0, 'L');

        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->SetTextColor(15, 23, 42); // Tetap, karena issuedDate saja yang diubah
        $pdf->Cell($contentWidth / 2, 6, $this->pdfText($targetPayout), 0, 1, 'R');

        $pdf->Ln(1);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(100, 116, 139); // Tetap, sesuai klarifikasi
        $pdf->MultiCell(0, 4.2, $this->pdfText($payoutFootnote), 0, 'L');

        $pdf->Ln(3);
        $this->pdfSectionDivider($pdf, $headerX, $contentWidth);
        $pdf->Ln(4);

        // Footer Penerbit & Tanggal
        $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->SetTextColor(24, 57, 45); // #18392d (Avenir Research)
        $pdf->Cell($contentWidth / 2, 5.5, $this->pdfText('Avenir Research'), 0, 0, 'L');

        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->SetTextColor(24, 57, 45); // #18392d (issuedDate)
        $pdf->Cell($contentWidth / 2, 5.5, $this->pdfText($issuedDate), 0, 1, 'R');

        $filename = 'Evaluasi-' . $this->sanitizeFilename($mitra['name']) . '-' . now()->format('F-Y') . '.pdf';

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
    
    private function pdfText(?string $text): string
    {
        $text = (string) $text;
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT', $text);
            if ($converted !== false) {
                return $converted;
            }
        }
        return str_replace(
            ['–', '—', '°', '•', '’', '“', '”', 'Rp', 'é', 'è', 'ê', 'á', 'í', 'ó', 'ú', 'ñ'],
            ['-', '-', '', '*', "'", '"', '"', 'Rp.', 'e', 'e', 'e', 'a', 'i', 'o', 'u', 'n'],
            $text
        );
    }

    private function pdfSectionDivider(\FPDF $pdf, float $x, float $width): void
    {
        $y = $pdf->GetY();
        $pdf->SetDrawColor(203, 213, 225);
        $pdf->SetLineWidth(0.3);
        $pdf->Line($x, $y, $x + $width, $y);
        $pdf->SetLineWidth(0.2);
    }

    private function truncate(string $text, int $limit): string
    {
        return strlen($text) > $limit ? substr($text, 0, $limit - 3) . '...' : $text;
    }

    private function sanitizeFilename(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9]+/', '-', $name);
        return trim($name ?: 'Mitra', '-');
    }

    public function updateEvaluation(
        Request $request,
        $id,
        $contentType,
        $contentId,
        MitraEvaluationService $service
    ) {
        $partner = Partner::findOrFail($id);
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'published_at' => 'nullable|date',
            'publication_url' => 'nullable|url|max:2048',
            'accuracy_score' => 'required|numeric|min:0|max:100',
            'analysis_score' => 'required|numeric|min:0|max:100',
            'originality_score' => 'required|numeric|min:0|max:100',
            'presentation_score' => 'required|numeric|min:0|max:100',
            'qc_status' => 'required|in:draft,revisions_requested,approved,rejected',
            'quality_gate_pass' => 'required|boolean',
            'strength' => 'nullable|string',
            'improvement' => 'nullable|string',
        ]);

        $finalScore = $service->calculateScore(
            (float) $data['accuracy_score'],
            (float) $data['analysis_score'],
            (float) $data['originality_score'],
            (float) $data['presentation_score']
        );

        $approved = $data['qc_status'] === 'approved' && (bool) $data['quality_gate_pass'];
        $honor = $approved ? $service->honorForScore($finalScore, true) : 0;

        DB::transaction(function () use ($partner, $contentType, $contentId, $data, $finalScore, $approved, $honor) {
            Partner::query()->lockForUpdate()->findOrFail($partner->id);

            $existingEvaluation = MitraEvaluation::query()
                ->where('partner_id', $partner->id)
                ->where('content_type', $contentType)
                ->where('content_id', (int) $contentId)
                ->lockForUpdate()
                ->first();

            if ($existingEvaluation?->batch_id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'qc_status' => 'Evaluasi karya yang sudah dibayar tidak dapat diubah.',
                ]);
            }

            MitraEvaluation::updateOrCreate(
                [
                    'partner_id' => $partner->id,
                    'content_type' => $contentType,
                    'content_id' => (int) $contentId,
                ],
                [
                'title' => $data['title'],
                'published_at' => $data['published_at'] ? Carbon::parse($data['published_at']) : null,
                'publication_url' => $data['publication_url'] ?? null,
                'accuracy_score' => $data['accuracy_score'],
                'analysis_score' => $data['analysis_score'],
                'originality_score' => $data['originality_score'],
                'presentation_score' => $data['presentation_score'],
                'final_score' => $finalScore,
                'qc_status' => $data['qc_status'],
                'quality_gate_pass' => (bool) $data['quality_gate_pass'],
                'strength' => $data['strength'] ?? null,
                'improvement' => $data['improvement'] ?? null,
                'approved_honor' => $honor,
                'approved_at' => $approved ? now() : null,
                ]
            );
        });

        return redirect()->back()->with('success', 'Evaluasi QC mitra berhasil disimpan!');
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
            'role' => $partner->user_id
                ? 'required|string|exists:roles,name'
                : 'nullable|string|exists:roles,name',
        ]);

        DB::transaction(function () use ($partner, $validated) {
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

            if ($partner->user_id && isset($validated['role'])) {
                User::findOrFail($partner->user_id)->syncRoles([$validated['role']]);
            }
        });

        return redirect()->back()->with('success', 'Data mitra berhasil diperbarui!');
    }

    public function destroy($id)
    {
        $partner = Partner::findOrFail($id);
        $partner->delete();

        return redirect()->back()->with('success', 'Mitra berhasil dihapus!');
    }
}
