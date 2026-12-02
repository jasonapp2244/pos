<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Calculator;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $users = User::where('role', User::ROLE_USER);

        return view('admin.dashboard', [
            'kpis' => [
                ['label' => 'Total users', 'value' => (clone $users)->count(), 'icon' => 'ti-users', 'tone' => 'brand', 'note' => 'View-only staff accounts'],
                ['label' => 'Active users', 'value' => (clone $users)->where('is_active', true)->count(), 'icon' => 'ti-user-check', 'tone' => 'success', 'note' => 'Can sign in right now'],
                ['label' => 'Sign-ins (7 days)', 'value' => AuditLog::where('action', 'login')->where('created_at', '>=', now()->subDays(7))->count(), 'icon' => 'ti-login', 'tone' => 'info', 'note' => 'All accounts'],
                ['label' => 'Calculators live', 'value' => Calculator::where('is_active', true)->count().' / '.Calculator::count(), 'icon' => 'ti-calculator', 'tone' => 'purple', 'note' => 'Switched on for users'],
            ],
            'signins' => $this->signinSeries(14),
            'calculators' => Calculator::withCount('users')->with('editor')->orderBy('id')->get(),
            'recent' => AuditLog::with('user')->latest('id')->limit(8)->get(),
            'newest' => User::where('role', User::ROLE_USER)->latest('id')->limit(5)->get(),
            'admins' => User::where('role', User::ROLE_ADMIN)->count(),
            'neverSignedIn' => (clone $users)->whereNull('last_login_at')->count(),
            'demoCount' => User::where('is_demo', true)->count(),
        ]);
    }

    /** Sign-ins per day for the last $days days (oldest first), for the CSS bar chart. */
    private function signinSeries(int $days): array
    {
        $from = Carbon::today()->subDays($days - 1);
        $counts = AuditLog::where('action', 'login')
            ->where('created_at', '>=', $from)
            ->get(['created_at'])
            ->groupBy(fn ($log) => $log->created_at->toDateString())
            ->map->count();

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i);
            $series[] = ['label' => $day->format('d M'), 'short' => $day->format('d'), 'count' => (int) ($counts[$day->toDateString()] ?? 0)];
        }
        $max = max(1, ...array_column($series, 'count'));
        foreach ($series as &$s) {
            $s['pct'] = (int) round($s['count'] / $max * 100);
        }

        return $series;
    }
}
