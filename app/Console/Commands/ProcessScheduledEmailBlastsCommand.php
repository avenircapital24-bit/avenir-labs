<?php

namespace App\Console\Commands;

use App\Jobs\ProcessEmailBlastJob;
use App\Models\EmailBlast;
use Illuminate\Console\Command;

class ProcessScheduledEmailBlastsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'email-blast:process-scheduled';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process and dispatch scheduled Brevo email blasts that have reached their trigger time';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dueBlasts = EmailBlast::query()
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->get();

        if ($dueBlasts->isEmpty()) {
            $this->info('No scheduled email blasts due for execution.');
            return self::SUCCESS;
        }

        $count = 0;
        foreach ($dueBlasts as $blast) {
            $this->info("Dispatching scheduled blast: [{$blast->id}] {$blast->title}");
            ProcessEmailBlastJob::dispatch($blast);
            $count++;
        }

        $this->info("Successfully dispatched {$count} scheduled email blast(s).");
        return self::SUCCESS;
    }
}
