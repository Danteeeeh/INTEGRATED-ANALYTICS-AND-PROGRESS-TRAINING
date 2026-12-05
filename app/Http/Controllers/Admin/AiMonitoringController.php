<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\StudentAiKnowledge;
use App\Models\StudentAiModel;
use App\Models\User;
use App\Services\AiMonitoringService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiMonitoringController extends Controller
{
    public function __construct(
        private AiMonitoringService $monitoring,
    ) {}

    public function index(Request $request): View
    {
        $logs = $this->filteredQuery($request)
            ->with('user.role')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $summary = [
            'total_events' => $this->filteredQuery($request)->count(),
            'feature_executions' => $this->filteredQuery($request)
                ->where('source', AiUsageLog::SOURCE_LOCAL_FEATURE)->count(),
            'api_requests' => $this->filteredQuery($request)
                ->where('source', AiUsageLog::SOURCE_EXTERNAL_API)->count(),
            'failed' => $this->filteredQuery($request)
                ->where('status', AiUsageLog::STATUS_FAILED)->count(),
            'total_tokens' => (int) $this->filteredQuery($request)->sum('total_tokens'),
            'estimated_cost' => (float) $this->filteredQuery($request)->sum('estimated_cost'),
            'active_users' => $this->filteredQuery($request)
                ->whereNotNull('user_id')->distinct('user_id')->count('user_id'),
            'calibrated_profiles' => StudentAiModel::whereNotNull('last_trained_at')->count(),
            'custom_notes' => StudentAiKnowledge::count(),
            'avg_rule_agreement' => round((float) (StudentAiModel::whereNotNull('accuracy')->avg('accuracy') ?? 0), 1),
        ];

        $byFeature = $this->filteredQuery($request)
            ->selectRaw('feature, COUNT(*) as total')
            ->groupBy('feature')
            ->orderByDesc('total')
            ->pluck('total', 'feature')
            ->toArray();

        $statusCounts = $this->filteredQuery($request)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $sourceCounts = $this->filteredQuery($request)
            ->selectRaw('source, COUNT(*) as total')
            ->groupBy('source')
            ->pluck('total', 'source')
            ->toArray();

        $usageByUser = $this->filteredQuery($request)
            ->whereNotNull('user_id')
            ->selectRaw('user_id, COUNT(*) as total, COALESCE(SUM(total_tokens), 0) as tokens')
            ->groupBy('user_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $userNames = User::whereIn('id', $usageByUser->pluck('user_id'))
            ->get(['id', 'first_name', 'last_name', 'email'])
            ->keyBy('id');

        // Daily trend for the selected window (defaults to the last 14 days).
        $dailyQuery = $this->filteredQuery($request);

        if (! $request->filled('from')) {
            $dailyQuery->where('created_at', '>=', now()->subDays(13)->startOfDay());
        }

        $usageByDate = $dailyQuery
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total, SUM(CASE WHEN source = ? THEN 1 ELSE 0 END) as api_total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed_total', [
                AiUsageLog::SOURCE_EXTERNAL_API,
                AiUsageLog::STATUS_FAILED,
            ])
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $users = User::orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email']);

        return view('admin.ai-monitoring.index', [
            'logs' => $logs,
            'summary' => $summary,
            'byFeature' => $byFeature,
            'statusCounts' => $statusCounts,
            'sourceCounts' => $sourceCounts,
            'usageByUser' => $usageByUser,
            'userNames' => $userNames,
            'usageByDate' => $usageByDate,
            'users' => $users,
            'featureLabels' => AiUsageLog::FEATURE_LABELS,
            'statusLabels' => AiUsageLog::STATUSES,
            'sourceLabels' => AiUsageLog::SOURCES,
            'apiConfigured' => $this->monitoring->integrationConfigured(),
            'activeNav' => 'ai_monitoring',
        ]);
    }

    /**
     * Every filter is applied to a fresh query so each aggregate reflects the
     * same slice as the history table.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = AiUsageLog::query();

        if ($request->filled('feature')) {
            $query->where('feature', $request->string('feature')->toString());
        }

        if ($request->filled('source')) {
            $query->where('source', $request->string('source')->toString());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->date('from')->toDateString());
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->date('to')->toDateString());
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function (Builder $q) use ($search) {
                $q->where('prompt_summary', 'like', "%{$search}%")
                    ->orWhere('response_summary', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('error_message', 'like', "%{$search}%")
                    ->orWhere('provider', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        return $query;
    }
}
