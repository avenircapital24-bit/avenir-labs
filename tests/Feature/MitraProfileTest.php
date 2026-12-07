<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\MitraEvaluation;
use App\Models\Partner;
use App\Models\Research;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MitraProfileTest extends TestCase
{
    use RefreshDatabase;

    protected User $mitraUser;
    protected Partner $partner;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('mitra', 'web');
        Role::findOrCreate('kontributor', 'web');

        $this->mitraUser = User::factory()->create([
            'name' => 'Budi Sudarsono',
            'email' => 'budi.mitra@test.id',
        ]);
        $this->mitraUser->assignRole('mitra');

        $this->partner = Partner::create([
            'user_id' => $this->mitraUser->id,
            'certification' => 'WPSA Analyst',
            'specializations' => ['Banking', 'Macroeconomy'],
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_name' => 'Budi Sudarsono',
            'is_verified' => true,
        ]);
    }

    public function test_mitra_public_profile_returns_correct_karya_count(): void
    {
        // 2 researches
        Research::create([
            'title' => 'Riset BBRI 2026',
            'slug' => 'riset-bbri-2026',
            'ticker' => 'BBRI',
            'author_id' => $this->mitraUser->id,
            'date' => now(),
        ]);

        Research::create([
            'title' => 'Riset BMRI 2026',
            'slug' => 'riset-bmri-2026',
            'ticker' => 'BMRI',
            'author_id' => $this->mitraUser->id,
            'date' => now(),
        ]);

        // 2 published articles
        Article::create([
            'title' => 'Analisis Saham Bank',
            'slug' => 'analisis-saham-bank',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        Article::create([
            'title' => 'Outlook Makro Q3',
            'slug' => 'outlook-makro-q3',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        // 1 draft article (should NOT be counted in public profile)
        Article::create([
            'title' => 'Draft Artikel',
            'slug' => 'draft-artikel',
            'user_id' => $this->mitraUser->id,
            'status' => 'draft',
        ]);

        $response = $this->get(route('mitra.profile.public', $this->mitraUser->id));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/PartnerProfile')
            ->has('researches', 2)
            ->has('articles', 2)
            ->where('contributor.name', 'Budi Sudarsono')
        );
    }

    public function test_mitra_list_page_returns_correct_konten_terbit_count(): void
    {
        // 1 research
        Research::create([
            'title' => 'Riset ASII 2026',
            'slug' => 'riset-asii-2026',
            'ticker' => 'ASII',
            'author_id' => $this->mitraUser->id,
            'date' => now(),
        ]);

        // 2 published articles
        Article::create([
            'title' => 'Industri Otomotif Indonesia',
            'slug' => 'industri-otomotif-indonesia',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        Article::create([
            'title' => 'EV Trend 2026',
            'slug' => 'ev-trend-2026',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $response = $this->get(route('mitra'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/Partners')
            ->has('contributors', 1)
            ->where('contributors.0.konten_terbit', 3) // 1 research + 2 articles
            ->where('contributors.0.kanal', 'Katalog & Artikel')
        );
    }

    public function test_published_research_without_report_date_is_visible_in_mitra_statistics(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Research::create([
            'title' => 'Riset Tanpa Tanggal Laporan',
            'slug' => 'riset-tanpa-tanggal-laporan',
            'author_id' => $this->mitraUser->id,
            'status' => 'published',
            'date' => null,
            'published_at' => null,
        ]);

        Research::create([
            'title' => 'Riset Masih Pending',
            'slug' => 'riset-masih-pending',
            'author_id' => $this->mitraUser->id,
            'status' => 'pending_approval',
            'date' => null,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.mitra.statistics', $this->partner->id));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Mitra/Statistics')
            ->where('summary.researches', 1)
            ->where('summary.published_works', 1)
            ->where('works.0.title', 'Riset Tanpa Tanggal Laporan')
        );
    }

    public function test_admin_approval_records_research_published_at(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $research = Research::create([
            'title' => 'Riset Untuk Disetujui',
            'slug' => 'riset-untuk-disetujui',
            'author_id' => $this->mitraUser->id,
            'status' => 'pending_approval',
            'date' => null,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.katalog-riset.approve', $research->id))
            ->assertRedirect();

        $research->refresh();

        $this->assertSame('published', $research->status);
        $this->assertNotNull($research->published_at);
    }

    public function test_admin_can_open_mitra_statistics(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Article::create([
            'title' => 'Evaluasi Mitra',
            'slug' => 'evaluasi-mitra',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.mitra.statistics', $this->partner->id));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Mitra/Statistics')
            ->where('mitra.name', 'Budi Sudarsono')
            ->where('summary.published_works', 1)
            ->where('works.0.title', 'Evaluasi Mitra')
        );
    }

    public function test_published_mitra_article_without_published_at_uses_created_at(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Article::create([
            'title' => 'Artikel Mitra Tanpa Tanggal Publikasi',
            'slug' => 'artikel-mitra-tanpa-tanggal-publikasi',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => null,
        ]);

        Article::create([
            'title' => 'Artikel Mitra Pending',
            'slug' => 'artikel-mitra-pending',
            'user_id' => $this->mitraUser->id,
            'status' => 'pending_approval',
            'published_at' => null,
        ]);

        Article::create([
            'title' => 'Artikel Mitra Draft',
            'slug' => 'artikel-mitra-draft',
            'user_id' => $this->mitraUser->id,
            'status' => 'draft',
            'published_at' => null,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.mitra.statistics', $this->partner->id));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->where('summary.articles', 1)
            ->where('summary.published_works', 1)
            ->where('works.0.title', 'Artikel Mitra Tanpa Tanggal Publikasi')
            ->where('works.0.published_at', fn ($value) => $value !== null)
        );
    }

    public function test_partner_qc_income_matches_admin_approved_honor(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $createEvaluatedArticle = function (string $slug, $publishedAt, string $status, bool $qualityGatePass, int $honor): void {
            $article = Article::create([
                'title' => $slug,
                'slug' => $slug,
                'user_id' => $this->mitraUser->id,
                'status' => 'published',
                'published_at' => $publishedAt,
            ]);

            MitraEvaluation::create([
                'partner_id' => $this->partner->id,
                'content_type' => 'article',
                'content_id' => $article->id,
                'title' => $article->title,
                'published_at' => $publishedAt,
                'final_score' => 90,
                'qc_status' => $status,
                'quality_gate_pass' => $qualityGatePass,
                'approved_honor' => $honor,
            ]);
        };

        $createEvaluatedArticle('Honor Bulan Ini', now()->startOfMonth()->addDays(2), 'approved', true, 140000);
        $createEvaluatedArticle('Honor Bulan Lalu', now()->subMonth()->endOfMonth(), 'approved', true, 150000);
        $createEvaluatedArticle('QC Gagal', now()->startOfMonth()->addDays(3), 'approved', false, 150000);
        $createEvaluatedArticle('Belum Disetujui', now()->startOfMonth()->addDays(4), 'draft', true, 0);

        $partnerResponse = $this->actingAs($this->mitraUser)->get(route('mitra.dashboard'));

        $partnerResponse->assertStatus(200);
        $partnerResponse->assertInertia(fn (Assert $page) => $page
            ->component('Mitra/Dashboard')
            ->where('monthlyQcHonor', 140000)
            ->where('cumulativeQcHonor', 290000)
        );

        $adminResponse = $this->actingAs($admin)->get(route('admin.mitra.statistics', $this->partner->id));

        $adminResponse->assertStatus(200);
        $adminResponse->assertInertia(fn (Assert $page) => $page
            ->where('summary.approved_honor', 290000)
            ->where('summary.unpaid_honor', 290000)
        );

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $monthlyAdminResponse = $this->actingAs($admin)->get(
            route('admin.mitra.statistics', $this->partner->id) . "?from={$monthStart}&to={$monthEnd}"
        );

        $monthlyAdminResponse->assertInertia(fn (Assert $page) => $page
            ->where('summary.approved_honor', 140000)
        );
    }

    public function test_admin_can_save_mitra_qc_evaluation(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $article = Article::create([
            'title' => 'QC Artikel Mitra',
            'slug' => 'qc-artikel-mitra',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $response = $this->actingAs($admin)->put(
            route('admin.mitra.evaluation.update', [
                'id' => $this->partner->id,
                'contentType' => 'article',
                'contentId' => $article->id,
            ]),
            [
                'title' => $article->title,
                'published_at' => now()->toDateString(),
                'publication_url' => 'https://example.test/artikel/qc-artikel-mitra',
                'accuracy_score' => 90,
                'analysis_score' => 85,
                'originality_score' => 80,
                'presentation_score' => 90,
                'qc_status' => 'approved',
                'quality_gate_pass' => true,
                'strength' => 'Analisis jelas.',
                'improvement' => 'Perkuat verifikasi primer.',
            ]
        );

        $response->assertRedirect();
        $this->assertDatabaseHas('mitra_evaluations', [
            'partner_id' => $this->partner->id,
            'content_type' => 'article',
            'content_id' => $article->id,
            'final_score' => 86,
            'qc_status' => 'approved',
        ]);
    }

    public function test_admin_can_record_paid_mitra_payout_and_retry_cannot_pay_twice(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Storage::fake('local');

        for ($index = 1; $index <= 3; $index++) {
            $article = Article::create([
                'title' => "Karya Payout {$index}",
                'slug' => "karya-payout-{$index}",
                'user_id' => $this->mitraUser->id,
                'status' => 'published',
                'published_at' => now(),
            ]);

            MitraEvaluation::create([
                'partner_id' => $this->partner->id,
                'content_type' => 'article',
                'content_id' => $article->id,
                'title' => $article->title,
                'published_at' => now(),
                'final_score' => 85,
                'qc_status' => 'approved',
                'quality_gate_pass' => true,
                'approved_honor' => 140000,
                'approved_at' => now(),
            ]);
        }

        $payload = [
            'transfer_reference' => 'TRF-AVENIR-2026-001',
            'proof' => UploadedFile::fake()->create('bukti-transfer.pdf', 100, 'application/pdf'),
        ];

        $this->actingAs($admin)
            ->post(route('admin.mitra.payouts.store', $this->partner->id), $payload)
            ->assertRedirect();

        $batch = \App\Models\MitraEvaluationBatch::firstOrFail();
        $this->assertSame('Paid', $batch->status);
        $this->assertSame(420000, (int) $batch->amount);
        $this->assertSame($admin->id, $batch->paid_by);
        $this->assertNotNull($batch->paid_at);
        Storage::disk('local')->assertExists($batch->proof_url);

        $this->assertDatabaseMissing('mitra_evaluations', [
            'partner_id' => $this->partner->id,
            'batch_id' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.mitra.statistics', $this->partner->id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.unpaid_honor', 0)
                ->where('summary.paid_honor', 420000)
                ->where('batches.0.paid_by', $admin->name)
                ->where('batches.0.proof_available', true)
            );

        $this->actingAs($admin)
            ->post(route('admin.mitra.payouts.store', $this->partner->id), [
                'transfer_reference' => 'TRF-AVENIR-2026-001-RETRY',
                'proof' => UploadedFile::fake()->create('bukti-transfer-ulang.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('payout');

        $this->assertDatabaseCount('mitra_evaluation_batches', 1);
        $this->actingAs($admin)
            ->get(route('admin.mitra.payout-proofs.download', $batch->id))
            ->assertOk();

        $this->actingAs($admin)->put(
            route('admin.mitra.evaluation.update', [
                'id' => $this->partner->id,
                'contentType' => 'article',
                'contentId' => 1,
            ]),
            [
                'title' => 'Karya yang sudah dibayar',
                'published_at' => now()->toDateString(),
                'accuracy_score' => 90,
                'analysis_score' => 90,
                'originality_score' => 90,
                'presentation_score' => 90,
                'qc_status' => 'approved',
                'quality_gate_pass' => true,
            ]
        )->assertSessionHasErrors('qc_status');
    }

    public function test_mitra_payout_requires_three_eligible_works_and_cleans_uncommitted_proof(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Storage::fake('local');

        for ($index = 1; $index <= 2; $index++) {
            $article = Article::create([
                'title' => "Karya Di Bawah Ambang {$index}",
                'slug' => "karya-di-bawah-ambang-{$index}",
                'user_id' => $this->mitraUser->id,
                'status' => 'published',
                'published_at' => now(),
            ]);

            MitraEvaluation::create([
                'partner_id' => $this->partner->id,
                'content_type' => 'article',
                'content_id' => $article->id,
                'title' => $article->title,
                'published_at' => now(),
                'final_score' => 85,
                'qc_status' => 'approved',
                'quality_gate_pass' => true,
                'approved_honor' => 140000,
            ]);
        }

        $this->actingAs($admin)
            ->post(route('admin.mitra.payouts.store', $this->partner->id), [
                'transfer_reference' => 'TRF-BELOW-THRESHOLD',
                'proof' => UploadedFile::fake()->create('bukti-transfer.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('payout');

        $this->assertDatabaseCount('mitra_evaluation_batches', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('mitra-payout-proofs'));
        $this->assertSame(2, MitraEvaluation::whereNull('batch_id')->count());
    }

    public function test_only_admin_can_submit_mitra_payout_or_download_proof(): void
    {
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('tim_internal', 'web');
        $internal = User::factory()->create();
        $internal->assignRole('tim_internal');
        Storage::fake('local');
        $proofPath = UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')
            ->store('mitra-payout-proofs', 'local');
        $batch = \App\Models\MitraEvaluationBatch::create([
            'partner_id' => $this->partner->id,
            'period_month' => now()->format('Y-m'),
            'amount' => 100000,
            'status' => 'Paid',
            'transfer_reference' => 'TRF-ADMIN-ONLY',
            'proof_url' => $proofPath,
            'paid_at' => now(),
        ]);

        $this->actingAs($internal)
            ->post(route('admin.mitra.payouts.store', $this->partner->id), [
                'transfer_reference' => 'TRF-UNAUTHORIZED',
                'proof' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->actingAs($internal)
            ->get(route('admin.mitra.payout-proofs.download', $batch->id))
            ->assertForbidden();
    }

    public function test_admin_can_download_mitra_evaluation_pdf(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get(route('admin.mitra.statistics.pdf', $this->partner->id));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertDownload('Evaluasi-Budi-Sudarsono-' . now()->format('F-Y') . '.pdf');
    }

    public function test_unverified_mitra_cannot_be_viewed_publicly(): void
    {
        $this->partner->update(['is_verified' => false]);

        $response = $this->get(route('mitra.profile.public', $this->mitraUser->id));

        $response->assertStatus(404);
    }
}
