<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Console\Commands;

use App\Enums\CheckStatus;
use App\Enums\CheckType;
use App\Jobs\ProcessPublicAmlCheck;
use App\Models\Check;
use App\Models\CheckProviderResult;
use Illuminate\Console\Command;

class BackfillPublicAmlCommand extends Command
{
    protected $signature = 'aml:publicaml-backfill
        {--id= : Только одна проверка}
        {--force : Обновить даже при свежем результате}
        {--sync : Выполнить синхронно, без очереди}
        {--dry-run : Только показать, что будет обработано}';

    protected $description = 'Догнать PublicAML для завершённых wallet-проверок (address/scan)';

    public function handle(): int
    {
        $query = Check::query()
            ->where('status', CheckStatus::Completed)
            ->whereIn('type', [CheckType::Address, CheckType::Scan])
            ->orderBy('id');

        if ($id = $this->option('id')) {
            $query->where('id', (int) $id);
        }

        $force = (bool) $this->option('force');
        $sync = (bool) $this->option('sync');
        $dryRun = (bool) $this->option('dry-run');
        $ttl = (int) config('publicaml.cache_ttl', 86400);

        $queued = 0;
        $skipped = 0;

        foreach ($query->cursor() as $check) {
            /** @var Check $check */
            $existing = $check->providerResult(CheckProviderResult::PROVIDER_PUBLICAML);
            $fresh = $existing
                && in_array($existing->status, [
                    CheckProviderResult::STATUS_COMPLETED,
                    CheckProviderResult::STATUS_NOT_FOUND,
                ], true)
                && $existing->checked_at !== null
                && $existing->checked_at->gt(now()->subSeconds($ttl));

            if ($fresh && ! $force) {
                $skipped++;
                continue;
            }

            if ($dryRun) {
                $this->line("check #{$check->id} {$check->type->value} {$check->subject}"
                    .($existing ? " (existing: {$existing->status})" : ' (no result)'));
                $queued++;
                continue;
            }

            if ($sync) {
                ProcessPublicAmlCheck::dispatchSync($check->id, $force);
            } else {
                ProcessPublicAmlCheck::dispatch($check->id, $force);
            }
            $queued++;
        }

        $mode = $dryRun ? 'would queue' : ($sync ? 'processed' : 'queued');
        $this->info("{$mode}: {$queued}, skipped (fresh result): {$skipped}");

        return self::SUCCESS;
    }
}
