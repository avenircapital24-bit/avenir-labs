<?php

namespace App\Console\Commands;

use App\Models\EmailBlast;
use App\Services\Brevo\BrevoEngagementService;
use Illuminate\Console\Command;

class SyncBrevoEngagementCommand extends Command
{
    protected $signature = 'brevo:sync-engagement {blast_id? : ID campaign EmailBlast tertentu} {--force : Paksa sinkronisasi ulang tanpa menunggu cache 5 menit}';
    protected $description = 'Sinkronkan event delivery, bounce, unique open, unique click, dan unsubscribe dari Brevo API ke email_blast_recipients';

    public function handle(BrevoEngagementService $service): int
    {
        $blastId = $this->argument('blast_id');
        $force = (bool) $this->option('force');

        $query = EmailBlast::whereIn('status', ['completed', 'processing']);
        if ($blastId) {
            $query->where('id', (int) $blastId);
        } else {
            $query->where('started_at', '>=', now()->subDays(14));
        }

        $blasts = $query->orderBy('id')->get();
        if ($blasts->isEmpty()) {
            $this->info('Tidak ada campaign untuk disinkronkan.');
            return self::SUCCESS;
        }

        foreach ($blasts as $blast) {
            $res = $service->syncCampaign($blast, $force);
            $summary = $service->summarizeCampaign($blast);
            $this->info(sprintf(
                'Blast #%d (%s): synced=%s matched=%d updated=%d | delivered=%d/%d soft_bounce=%d hard_bounce=%d open_human=%d open_proxy=%d click=%d unsub=%d',
                $blast->id,
                $blast->title,
                $res['synced'] ? 'yes' : ('no:' . ($res['reason'] ?? '')),
                $res['matched_events'],
                $res['updated_recipients'],
                $summary['delivered'] ?? 0,
                $summary['sent'] ?? 0,
                $summary['soft_bounces'] ?? 0,
                $summary['hard_bounces'] ?? 0,
                $summary['unique_opens_human'] ?? 0,
                $summary['unique_opens_proxy'] ?? 0,
                $summary['unique_clicks'] ?? 0,
                $summary['unsubscribed'] ?? 0
            ));
        }

        return self::SUCCESS;
    }
}
