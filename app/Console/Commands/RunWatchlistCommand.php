<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Console\Commands;

use App\Jobs\DispatchAmlWebhookJob;
use App\Models\WatchItem;
use App\Services\Ops\ActivityLogger;
use App\Services\Screening\ScreeningService;
use App\Models\Check;
use Illuminate\Console\Command;

class RunWatchlistCommand extends Command
{
    protected $signature = 'aml:watch-run';

    protected $description = 'Re-screen due watchlist subjects';

    public function handle(ScreeningService $screening, ActivityLogger $logger): int
    {
        $due = WatchItem::query()->with(['user', 'lastCheck'])->get()->filter(fn (WatchItem $item) => $item->isDue());

        foreach ($due as $item) {
            $user = $item->user;
            if (! $user) {
                continue;
            }

            $source = $item->lastCheck;
            $fresh = $source
                ? $screening->rerun($source, $user)
                : $screening->runAddress($user, $item->subject, $item->chain_id ?: 'tron', [
                    'case_id' => $item->case_id,
                ]);

            $previous = $item->last_verdict;
            $item->update([
                'last_check_id' => $fresh->id,
                'last_verdict' => $fresh->verdict,
                'last_run_at' => now(),
            ]);

            $escalated = Check::verdictRank($fresh->verdict) > Check::verdictRank($previous);
            if (! $escalated && $source) {
                $escalated = $this->publicAmlWorsened($source, $fresh);
            }

            if ($escalated) {
                $logger->record($user, 'watch', $fresh, ['watch_id' => $item->id]);
                DispatchAmlWebhookJob::forCheck('watch.alerted', $fresh->loadMissing('user'));
            }
        }

        $this->info('Watchlist run complete ('.$due->count().').');

        return self::SUCCESS;
    }

    /**
     * Alert when the PublicAML signal worsened even though the overall
     * verdict rank stayed the same (score jump or level escalation).
     */
    private function publicAmlWorsened(Check $previous, Check $fresh): bool
    {
        $prev = $previous->providerResult(\App\Models\CheckProviderResult::PROVIDER_PUBLICAML);
        $curr = $fresh->providerResult(\App\Models\CheckProviderResult::PROVIDER_PUBLICAML);

        if (! $prev || ! $curr) {
            return false;
        }
        if ($curr->status !== \App\Models\CheckProviderResult::STATUS_COMPLETED) {
            return false;
        }

        $levelRank = fn (?string $level) => match (strtoupper((string) $level)) {
            'CRITICAL' => 4,
            'HIGH' => 3,
            'MEDIUM' => 2,
            'LOW' => 1,
            default => 0,
        };

        if ($levelRank($curr->risk_level) > $levelRank($prev->risk_level)) {
            return true;
        }

        $delta = (int) ($curr->risk_score ?? 0) - (int) ($prev->risk_score ?? 0);

        return $delta >= (int) config('publicaml.watch_score_delta', 10);
    }
}
