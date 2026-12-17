<?php

namespace App\Http\Controllers;

use App\Models\BackupJob;
use App\Models\Director;
use App\Models\Host;
use App\Models\Run;
use App\Models\StorageDevice;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = auth()->user();
        $visible = fn ($q) => $q->visibleTo($user);

        $stats = [
            'directors' => Director::visibleTo($user)->count(),
            'hosts' => Host::whereHas('director', $visible)->count(),
            'jobs' => BackupJob::where('enabled', true)->whereHas('host.director', $visible)->count(),
            'restore_points' => Run::where('status', 'success')->whereHas('job.host.director', $visible)->count(),
        ];

        // Fleet health.
        $failed24h = Run::where('status', 'failed')->where('created_at', '>=', now()->subDay())
            ->whereHas('job.host.director', $visible)->count();

        $staleHosts = Host::where('connection_type', 'agent')
            ->whereHas('director', $visible)
            ->whereNotNull('api_key')
            ->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinutes(10)))
            ->count();

        $devices = StorageDevice::whereHas('director', $visible)->whereNotNull('total_bytes')->get();
        $storage = [
            'total' => (int) $devices->sum('total_bytes'),
            'used' => (int) $devices->sum('used_bytes'),
        ];

        $attention = Run::whereIn('status', ['failed', 'warn'])
            ->whereHas('job.host.director', $visible)
            ->with('job:id,name,host_id', 'job.host:id,name')
            ->latest()->limit(5)->get();

        $runs = Run::whereHas('job.host.director', $visible)
            ->with('job:id,name,host_id', 'job.host:id,name')
            ->latest()->limit(8)->get();

        // 14-day backup activity for the dashboard sparkline. Pulled in one query
        // and bucketed in SQL rather than in PHP. The previous version hydrated
        // every run in the window into Eloquent models and then walked that
        // collection once per day; the same shape in monitor-mgr peaked at 344 MB
        // against a 256 MB pool and 500'd the dashboard once the table grew.
        // DATE() and a conditional SUM are available on both SQLite and MySQL, so
        // the portability the old comment protected still holds. app.timezone is
        // UTC and timestamps are stored in it, so DATE() and startOfDay() agree
        // on day boundaries.
        $since = now()->subDays(13)->startOfDay();
        $buckets = Run::whereHas('job.host.director', $visible)
            ->where('created_at', '>=', $since)
            ->groupBy('day')
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) as success_total")
            ->selectRaw("SUM(CASE WHEN status IN ('failed', 'warn') THEN 1 ELSE 0 END) as issues_total")
            ->get()
            ->keyBy('day');

        $activity = collect(range(0, 13))->map(function ($i) use ($buckets) {
            $day = now()->subDays(13 - $i)->startOfDay();
            $row = $buckets->get($day->format('Y-m-d'));

            return [
                'label' => $day->format('M j'),
                'total' => (int) ($row->total ?? 0),
                'success' => (int) ($row->success_total ?? 0),
                'issues' => (int) ($row->issues_total ?? 0),
            ];
        })->all();

        $windowTotal = (int) array_sum(array_column($activity, 'total'));
        $windowSuccess = (int) array_sum(array_column($activity, 'success'));
        $successRate = $windowTotal ? (int) round($windowSuccess / $windowTotal * 100) : null;
        $storageDeviceCount = $devices->count();

        return view('dashboard', compact(
            'stats', 'runs', 'failed24h', 'staleHosts', 'storage', 'attention',
            'activity', 'windowTotal', 'successRate', 'storageDeviceCount',
        ));
    }
}
