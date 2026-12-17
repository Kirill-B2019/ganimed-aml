<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Http\Controllers;

use App\Enums\CheckStatus;
use App\Enums\CheckVerdict;
use App\Models\Check;
use App\Models\CheckProviderResult;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $from = $request->date('from') ?? now()->subDays(30)->startOfDay();
        $to = $request->date('to') ?? now()->endOfDay();
        $fromDay = Carbon::parse($from)->startOfDay();
        $toDay = Carbon::parse($to)->endOfDay();

        $query = Check::query()
            ->when(! $user->is_admin, fn ($q) => $q->where('user_id', $user->id))
            ->whereBetween('created_at', [$fromDay, $toDay]);

        $stats = [
            'total' => (clone $query)->count(),
            'clear' => (clone $query)->whereIn('verdict', CheckVerdict::clearLike())->count(),
            'review' => (clone $query)->where('verdict', CheckVerdict::Review)->count(),
            'block' => (clone $query)->where('verdict', CheckVerdict::Block)->count(),
            'pending' => (clone $query)->where('status', CheckStatus::Pending)->count(),
        ];

        $latest = (clone $query)->latest()->limit(8)->get();
        $queue = (clone $query)
            ->whereIn('verdict', [CheckVerdict::Review, CheckVerdict::Block])
            ->latest()
            ->limit(12)
            ->get();

        $providerResults = CheckProviderResult::query()
            ->whereHas('check', fn ($checks) => $checks
                ->when(! $user->is_admin, fn ($checks) => $checks->where('user_id', $user->id))
                ->whereBetween('created_at', [$fromDay, $toDay])
                ->whereIn('type', ['address', 'scan']));
        $providerWaiting = (clone $providerResults)->whereIn('status', [
            CheckProviderResult::STATUS_PENDING,
            CheckProviderResult::STATUS_PROCESSING,
        ]);
        $providerIssues = (clone $providerResults)
            ->whereIn('status', [
                CheckProviderResult::STATUS_PENDING,
                CheckProviderResult::STATUS_PROCESSING,
                CheckProviderResult::STATUS_FAILED,
            ])
            ->with(['check.user'])
            ->latest()
            ->limit(10)
            ->get();
        $staleBefore = now()->subMinutes(5);

        $goplusUsage = null;
        if ($user->is_admin) {
            $goplusUsage = [
                'calls' => (int) Cache::get('goplus:calls:'.now()->toDateString(), 0),
                'budget' => (int) config('goplus.daily_call_budget', 0),
                'resets_at' => now()->addDay()->startOfDay(),
            ];
        }

        return view('dashboard', [
            'stats' => $stats,
            'latest' => $latest,
            'queue' => $queue,
            'providerWaitingCount' => (clone $providerWaiting)->count(),
            'providerFailedCount' => (clone $providerResults)
                ->where('status', CheckProviderResult::STATUS_FAILED)
                ->count(),
            'providerStaleCount' => (clone $providerWaiting)
                ->where('created_at', '<=', $staleBefore)
                ->count(),
            'providerIssues' => $providerIssues,
            'goplusUsage' => $goplusUsage,
            'from' => $fromDay->toDateString(),
            'to' => $toDay->toDateString(),
        ]);
    }
}
