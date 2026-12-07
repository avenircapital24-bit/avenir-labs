<?php

namespace App\Services\Mitra;

use App\Models\Article;
use App\Models\MitraEvaluation;
use App\Models\MitraEvaluationBatch;
use App\Models\Partner;
use App\Models\Research;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MitraEvaluationService
{
    public function calculateScore(
        float $accuracy,
        float $analysis,
        float $originality,
        float $presentation
    ): int {
        $weighted = ($accuracy * 0.30) + ($analysis * 0.30)
            + ($originality * 0.25) + ($presentation * 0.15);

        return (int) round($weighted, 0, PHP_ROUND_HALF_UP);
    }

    public function honorForScore(?int $score, bool $qualityGatePass = true): int
    {
        if (! $qualityGatePass || $score === null) {
            return 0;
        }

        return match (true) {
            $score >= 90 => 150000,
            $score >= 80 => 140000,
            $score >= 70 => 130000,
            $score >= 60 => 115000,
            default => 0,
        };
    }

    public function statusForScore(?int $score): string
    {
        if ($score === null) {
            return 'Belum dinilai';
        }

        return match (true) {
            $score >= 90 => 'Institutional Grade',
            $score >= 80 => 'Advanced Research',
            $score >= 70 => 'Standard Research',
            $score >= 60 => 'Basic Research',
            default => 'Perlu revisi',
        };
    }

    public function incomeSummary(Partner $partner): array
    {
        $approvedRows = $this->evaluatedWorkRows($partner, null, null)
            ->where('approved', true);
        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();

        $monthlyIncome = $approvedRows
            ->filter(function (array $work) use ($monthStart, $monthEnd) {
                $publishedAt = Carbon::parse($work['published_at']);

                return $publishedAt->gte($monthStart) && $publishedAt->lte($monthEnd);
            })
            ->sum('honor');

        return [
            'monthly_income' => (int) $monthlyIncome,
            'cumulative_income' => (int) $approvedRows->sum('honor'),
        ];
    }

    public function dashboard(Partner $partner, ?string $from = null, ?string $to = null): array
    {
        $fromDate = $from ? Carbon::parse($from)->startOfDay() : null;
        $toDate = $to ? Carbon::parse($to)->endOfDay() : null;

        $workRows = $this->evaluatedWorkRows($partner, $fromDate, $toDate);
        $evaluated = $workRows->whereNotNull('final_score');
        $approvedRows = $workRows->where('approved', true);
        $unpaidApproved = $approvedRows->whereNull('batch_id');
        $averageScore = $evaluated->count() > 0
            ? round($evaluated->avg('final_score'), 1)
            : null;
        $approvedHonor = (int) $approvedRows->sum('honor');
        $unpaidHonor = (int) $unpaidApproved->sum('honor');
        $countSinceLastBatch = $unpaidApproved->count();
        $honorEligibility = $this->honorEligibility($partner);
        $eligibleForPayout = $honorEligibility['eligible'];

        $batches = MitraEvaluationBatch::where('partner_id', $partner->id)
            ->with('paidBy:id,name')
            ->orderByDesc('period_month')
            ->get()
            ->map(fn (MitraEvaluationBatch $batch) => [
                'id' => $batch->id,
                'period_month' => $batch->period_month,
                'amount' => (float) $batch->amount,
                'status' => $batch->status,
                'paid_at' => $batch->paid_at?->toISOString(),
                'paid_by' => $batch->paidBy?->name,
                'transfer_reference' => $batch->transfer_reference,
                'proof_available' => (bool) $batch->proof_url,
                'admin_notes' => $batch->admin_notes,
            ]);

        $paidHonor = (int) $batches->where('status', 'Paid')->sum('amount');
        $rolloverHonor = $batches->where('status', 'Rollover')->sum('amount');

        $user = $partner->user()->first();
        $profile = $user
            ? DB::table('user_profiles')->where('user_id', $user->id)->first()
            : null;

        return [
            'mitra' => [
                'id' => $partner->id,
                'name' => $user?->name ?: 'Mitra Analis',
                'email' => $user?->email,
                'certification' => $partner->certification,
                'specializations' => $partner->specializations ?: [],
                'position' => $profile?->position,
                'is_verified' => (bool) $partner->is_verified,
            ],
            'period' => [
                'from' => $from,
                'to' => $to,
            ],
            'summary' => [
                'published_works' => $workRows->count(),
                'articles' => $workRows->where('content_type', 'article')->count(),
                'researches' => $workRows->where('content_type', 'research')->count(),
                'average_score' => $averageScore,
                'approved_count' => $approvedRows->count(),
                'approved_honor' => $approvedHonor,
                'unpaid_honor' => $unpaidHonor,
                'paid_honor' => $paidHonor,
                'rollover_honor' => (int) $rolloverHonor,
                'count_since_last_batch' => $countSinceLastBatch,
                'eligible_for_payout' => $eligibleForPayout,
                'honor_eligibility' => $honorEligibility,
                'threshold_status' => $eligibleForPayout
                    ? 'Syarat pencairan terpenuhi'
                    : 'Belum memenuhi syarat; honor digabung ke periode berikutnya',
            ],
            'works' => $workRows->values()->all(),
            'batches' => $batches->values()->all(),
        ];
    }

    public function createPaidBatch(
        Partner $partner,
        string $transferReference,
        string $proofPath,
        string $paidBy
    ): MitraEvaluationBatch {
        return DB::transaction(function () use ($partner, $transferReference, $proofPath, $paidBy) {
            $partner = Partner::query()
                ->lockForUpdate()
                ->findOrFail($partner->id);

            $eligibility = $this->honorEligibility($partner);

            if (! $eligibility['eligible']) {
                throw ValidationException::withMessages([
                    'payout' => 'Pencairan hanya dapat diproses jika memenuhi salah satu syarat: 3 riset bulan berjalan, 10 artikel bulan berjalan, atau 2 riset + 6 artikel bulan berjalan. Honor yang belum memenuhi syarat akan digabung ke periode berikutnya.',
                ]);
            }

            $evaluations = MitraEvaluation::query()
                ->where('partner_id', $partner->id)
                ->where('qc_status', 'approved')
                ->where('quality_gate_pass', true)
                ->whereNull('batch_id')
                ->where(function ($query) use ($partner) {
                    $query->where(function ($query) use ($partner) {
                        $query->where('content_type', 'article')
                            ->whereIn('content_id', Article::query()
                                ->select('id')
                                ->where('user_id', $partner->user_id)
                                ->where('status', 'published'));
                    })->orWhere(function ($query) use ($partner) {
                        $query->where('content_type', 'research')
                            ->whereIn('content_id', Research::query()
                                ->select('id')
                                ->where('author_id', $partner->user_id)
                                ->where('status', 'published'));
                    });
                })
                ->lockForUpdate()
                ->get();

            $amount = (int) $evaluations->sum(function (MitraEvaluation $evaluation) {
                return (int) ($evaluation->approved_honor
                    ?: $this->honorForScore(
                        $evaluation->final_score !== null ? (int) $evaluation->final_score : null,
                        true
                    ));
            });

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'payout' => 'Tidak ada honor yang dapat dicairkan pada batch ini.',
                ]);
            }

            $paidAt = now();
            $batch = MitraEvaluationBatch::create([
                'partner_id' => $partner->id,
                'period_month' => $paidAt->format('Y-m'),
                'amount' => $amount,
                'status' => 'Paid',
                'transfer_reference' => $transferReference,
                'proof_url' => $proofPath,
                'paid_at' => $paidAt,
                'paid_by' => $paidBy,
            ]);

            MitraEvaluation::whereIn('id', $evaluations->pluck('id'))
                ->update([
                    'batch_id' => $batch->id,
                    'updated_at' => $paidAt,
                ]);

            return $batch;
        });
    }

    public function honorEligibility(Partner $partner): array
    {
        $counts = $this->currentMonthPublishedCounts($partner);

        $researchCount = $counts['research'];
        $articleCount = $counts['article'];

        $researchThree = $researchCount >= 3;
        $articleTen = $articleCount >= 10;
        $combo = $researchCount >= 2 && $articleCount >= 6;

        return [
            'eligible' => $researchThree || $articleTen || $combo,
            'period' => now()->format('Y-m'),
            'period_label' => now()->locale('id')->translatedFormat('F Y'),
            'research_count' => $researchCount,
            'article_count' => $articleCount,
            'criteria' => [
                'research_three' => [
                    'label' => '3 riset dalam 1 periode',
                    'actual' => $researchCount,
                    'required' => 3,
                    'passed' => $researchThree,
                ],
                'article_ten' => [
                    'label' => '10 artikel dalam 1 periode',
                    'actual' => $articleCount,
                    'required' => 10,
                    'passed' => $articleTen,
                ],
                'research_article_combo' => [
                    'label' => '2 riset + 6 artikel dalam 1 periode',
                    'actual_research' => $researchCount,
                    'required_research' => 2,
                    'actual_article' => $articleCount,
                    'required_article' => 6,
                    'passed' => $combo,
                ],
            ],
        ];
    }

    private function currentMonthPublishedCounts(Partner $partner): array
    {
        $start = now()->startOfMonth();
        $end = now()->endOfMonth();

        return [
            'research' => Research::query()
                ->where('author_id', $partner->user_id)
                ->where('status', 'published')
                ->whereNotNull('published_at')
                ->whereBetween('published_at', [$start, $end])
                ->count(),
            'article' => Article::query()
                ->where('user_id', $partner->user_id)
                ->where('status', 'published')
                ->whereNotNull('published_at')
                ->whereBetween('published_at', [$start, $end])
                ->count(),
        ];
    }

    private function evaluatedWorkRows(Partner $partner, ?Carbon $from, ?Carbon $to): Collection
    {
        $works = $this->publishedWorks($partner, $from, $to);
        $evaluations = MitraEvaluation::where('partner_id', $partner->id)
            ->get()
            ->keyBy(fn (MitraEvaluation $evaluation) => $evaluation->content_type . ':' . $evaluation->content_id);

        return $works->map(function (array $work) use ($evaluations) {
            $key = $work['content_type'] . ':' . $work['content_id'];
            /** @var MitraEvaluation|null $evaluation */
            $evaluation = $evaluations->get($key);

            $score = $evaluation?->final_score !== null
                ? (int) $evaluation->final_score
                : null;
            $approved = $evaluation
                && $evaluation->qc_status === 'approved'
                && $evaluation->quality_gate_pass;

            return [
                'content_type' => $work['content_type'],
                'content_id' => $work['content_id'],
                'title' => $evaluation?->title ?: $work['title'],
                'published_at' => $work['published_at']?->toISOString(),
                'publication_url' => $evaluation?->publication_url ?: $work['publication_url'],
                'accuracy_score' => $evaluation?->accuracy_score,
                'analysis_score' => $evaluation?->analysis_score,
                'originality_score' => $evaluation?->originality_score,
                'presentation_score' => $evaluation?->presentation_score,
                'final_score' => $score,
                'status' => $score === null ? 'Belum dinilai' : $this->statusForScore($score),
                'qc_status' => $evaluation?->qc_status ?: 'unreviewed',
                'quality_gate_pass' => $evaluation ? (bool) $evaluation->quality_gate_pass : null,
                'approved' => $approved,
                'honor' => $approved ? (int) ($evaluation->approved_honor ?: $this->honorForScore($score, true)) : 0,
                'batch_id' => $evaluation?->batch_id,
                'strength' => $evaluation?->strength,
                'improvement' => $evaluation?->improvement,
            ];
        });
    }

    private function publishedWorks(Partner $partner, ?Carbon $from, ?Carbon $to): Collection
    {
        $rows = collect();

        $articles = Article::where('user_id', $partner->user_id)
            ->where('status', 'published')
            ->get();

        foreach ($articles as $article) {
            $date = $article->published_at ?: $article->created_at;
            $publishedAt = $date ? Carbon::parse($date) : null;
            if ($publishedAt && $this->withinPeriod($publishedAt, $from, $to)) {
                $rows->push([
                    'content_type' => 'article',
                    'content_id' => $article->id,
                    'title' => $article->title,
                    'published_at' => $publishedAt,
                    'publication_url' => $article->slug ? url('/artikel/' . $article->slug) : null,
                ]);
            }
        }

        $researches = Research::where('author_id', $partner->user_id)
            ->where('status', 'published')
            ->get();

        foreach ($researches as $research) {
            $publishedAt = $this->researchPublishedAt($research);
            if ($publishedAt && $this->withinPeriod($publishedAt, $from, $to)) {
                $rows->push([
                    'content_type' => 'research',
                    'content_id' => $research->id,
                    'title' => $research->title,
                    'published_at' => $publishedAt,
                    'publication_url' => $research->slug ? url('/katalog/' . $research->slug) : null,
                ]);
            }
        }

        return $rows->sortByDesc(fn (array $row) => $row['published_at'])->values();
    }

    private function researchPublishedAt(Research $research): ?Carbon
    {
        if ($research->getAttribute('published_at')) {
            return Carbon::parse($research->getAttribute('published_at'));
        }

        if ($research->getAttribute('date')) {
            try {
                return Carbon::parse($research->getAttribute('date'));
            } catch (\Throwable) {
                return null;
            }
        }

        if ($research->getAttribute('created_at')) {
            return Carbon::parse($research->getAttribute('created_at'));
        }

        return null;
    }

    private function withinPeriod(Carbon $date, ?Carbon $from, ?Carbon $to): bool
    {
        return (! $from || $date->gte($from)) && (! $to || $date->lte($to));
    }
}
