<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'view' => ['nullable', 'in:personal,admin'], 'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'user' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $admin = $request->user()->is_admin && ($filters['view'] ?? '') !== 'personal';
        abort_if(($filters['view'] ?? '') === 'admin' && ! $request->user()->is_admin, 403);
        if (! $admin) {
            $query = $request->user()->generations();

            return Inertia::render('Dashboard', [
                'summary' => [
                    'generations' => (clone $query)->count(),
                    'succeeded' => (clone $query)->where('status', 'succeeded')->count(),
                    'active' => (clone $query)->whereIn('status', ['queued', 'processing'])->count(),
                    'spent' => (int) (clone $query)->sum('actual_charge'),
                    'reserved' => (int) (clone $query)->whereIn('status', ['queued', 'processing'])->sum('reserved_charge'),
                ],
                'recentGenerations' => (clone $query)->latest('id')->limit(5)->get(),
                'hasActive' => (clone $query)->whereIn('status', ['queued', 'processing'])->exists(),
            ]);
        }
        $today = now('UTC');
        $from = $filters['from'] ?? $today->copy()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? $today->toDateString();
        $query = Generation::query()->where('status', 'succeeded')->where('completed_at', '>=', $from.' 00:00:00')->where('completed_at', '<=', $to.' 23:59:59')
            ->when($filters['user'] ?? null, fn ($q, $user) => $q->where('user_id', $user));
        $daily = (clone $query)->selectRaw('DATE(completed_at) as date, COUNT(*) as generations, SUM(actual_charge) as charged, SUM(provider_cost) as provider_cost')->groupByRaw('DATE(completed_at)')->orderByDesc('date')->get();
        $users = (clone $query)->selectRaw('user_id, COUNT(*) as generations, SUM(actual_charge) as charged, SUM(provider_cost) as provider_cost')->with('user:id,name,email')->groupBy('user_id')->orderByDesc('charged')->get();
        $charged = (int) (clone $query)->sum('actual_charge');
        $cost = (int) (clone $query)->sum('provider_cost');

        return Inertia::render('AppUsage/Index', [
            'summary' => ['charged' => $charged, 'provider_cost' => $cost, 'profit' => $charged - $cost, 'generations' => (clone $query)->count()],
            'daily' => $daily, 'byUser' => $users,
            'reconciliation' => Cache::get('pixelforge.reconciliation'),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['from' => $from, 'to' => $to, 'user' => $filters['user'] ?? ''],
        ]);
    }
}
