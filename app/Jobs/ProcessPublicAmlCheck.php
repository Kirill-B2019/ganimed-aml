<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Jobs;

use App\Enums\CheckStatus;
use App\Models\Check;
use App\Services\Ops\ActivityLogger;
use App\Services\PublicAml\PublicAmlException;
use App\Services\PublicAml\PublicAmlService;
use App\Services\Risk\ProviderAggregationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessPublicAmlCheck implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public int $checkId,
        public bool $force = false,
    ) {}

    public function backoff(): int
    {
        return max(1, (int) config('publicaml.retry_delay_ms', 300) / 1000);
    }

    public function handle(
        PublicAmlService $publicAml,
        ProviderAggregationService $aggregation,
        ActivityLogger $activity,
    ): void {
        $check = Check::query()->find($this->checkId);
        if (! $check || $check->status === CheckStatus::Failed) {
            return;
        }

        $this->inheritPreviousResult($check);

        if (! $publicAml->supports($check)) {
            $this->markUnsupported($check, $publicAml);
            $aggregation->finalize($check->refresh());

            return;
        }

        try {
            $publicAml->run($check, $this->force);
        } catch (PublicAmlException $e) {
            // On a real queue, release for a later retry; on sync there
            // is no delayed retry, so record the failure immediately.
            if ($this->attempts() < $this->tries && config('queue.default') !== 'sync') {
                $this->release($this->backoff());

                return;
            }

            $publicAml->markFailed($check, $e->getMessage());
            $aggregation->finalize($check->refresh());

            return;
        }

        $aggregation->finalize($check->refresh());
        $activity->record($check->user, 'publicaml_checked', $check);
    }

    public function failed(?Throwable $exception): void
    {
        $check = Check::query()->find($this->checkId);
        if (! $check || $check->status === CheckStatus::Failed) {
            return;
        }

        app(PublicAmlService::class)->markFailed(
            $check,
            $exception?->getMessage() ?? 'PublicAML check failed.'
        );
        app(ProviderAggregationService::class)->finalize($check->refresh());
    }

    /**
     * Reuse a fresh PublicAML result from the previous check (rerun)
     * instead of calling the API again.
     */
    private function inheritPreviousResult(Check $check): void
    {
        if ($this->force || $check->previous_check_id === null) {
            return;
        }
        if ($check->providerResult(\App\Models\CheckProviderResult::PROVIDER_PUBLICAML)) {
            return;
        }

        $previous = \App\Models\CheckProviderResult::query()
            ->where('check_id', $check->previous_check_id)
            ->where('provider', \App\Models\CheckProviderResult::PROVIDER_PUBLICAML)
            ->whereIn('status', [
                \App\Models\CheckProviderResult::STATUS_COMPLETED,
                \App\Models\CheckProviderResult::STATUS_NOT_FOUND,
            ])
            ->latest('checked_at')
            ->first();

        if (! $previous || $previous->checked_at === null) {
            return;
        }
        $ttl = (int) config('publicaml.cache_ttl', 86400);
        if ($previous->checked_at->lte(now()->subSeconds($ttl))) {
            return;
        }

        \App\Models\CheckProviderResult::query()->create([
            'check_id' => $check->id,
            'provider' => \App\Models\CheckProviderResult::PROVIDER_PUBLICAML,
            'status' => $previous->status,
            'verdict' => $previous->verdict,
            'risk_score' => $previous->risk_score,
            'risk_level' => $previous->risk_level,
            'payload' => $previous->payload,
            'error' => $previous->error,
            'checked_at' => $previous->checked_at,
        ]);
    }

    private function markUnsupported(Check $check, PublicAmlService $publicAml): void
    {
        $result = $check->providerResult(\App\Models\CheckProviderResult::PROVIDER_PUBLICAML)
            ?? new \App\Models\CheckProviderResult([
                'check_id' => $check->id,
                'provider' => \App\Models\CheckProviderResult::PROVIDER_PUBLICAML,
            ]);
        $result->fill([
            'status' => \App\Models\CheckProviderResult::STATUS_UNSUPPORTED,
            'error' => 'PublicAML is disabled or the chain/type is not supported.',
            'checked_at' => now(),
        ])->save();
    }
}
