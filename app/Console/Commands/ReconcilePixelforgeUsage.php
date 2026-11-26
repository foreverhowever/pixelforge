<?php

namespace App\Console\Commands;

use App\Models\Generation;
use App\Services\PixelforgeClient;
use Brick\Math\BigDecimal;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class ReconcilePixelforgeUsage extends Command
{
    protected $signature = 'pixelforge:reconcile {--from=} {--to=}';

    protected $description = 'Compare exact local provider costs with Pixelforge usage by UTC completion date';

    public function handle(PixelforgeClient $client): int
    {
        $from = $this->option('from') ?: now('UTC')->subDays(29)->toDateString();
        $to = $this->option('to') ?: now('UTC')->toDateString();
        $validator = validator(['from' => $from, 'to' => $to], ['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        if ($validator->fails() || abs(Carbon::parse($from)->diffInDays(Carbon::parse($to))) > 91) {
            $this->error('Provide an inclusive UTC date range of at most 92 days.');

            return self::FAILURE;
        }
        $usage = $client->usage($from, $to);
        $local = Generation::query()->where('status', 'succeeded')->whereBetween('completed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->selectRaw('DATE(completed_at) as date, SUM(provider_cost) as cost, COUNT(*) as generations')->groupByRaw('DATE(completed_at)')->get()->keyBy('date');
        $rows = [];
        foreach ($usage['data'] as $day) {
            $provider = BigDecimal::of($day['cost_usd'])->multipliedBy(1_000_000_000)->toInt();
            $cost = (int) ($local->get($day['date'])?->cost ?? 0);
            $count = (int) ($local->get($day['date'])?->generations ?? 0);
            $rows[] = ['date' => $day['date'], 'local_cost' => $cost, 'provider_cost' => $provider, 'difference' => $cost - $provider, 'local_generations' => $count, 'provider_generations' => $day['generations']];
        }
        Cache::forever('pixelforge.reconciliation', ['checked_at' => now()->toIso8601String(), 'from' => $from, 'to' => $to, 'days' => $rows]);
        $mismatches = count(array_filter($rows, fn ($row) => $row['difference'] !== 0 || $row['local_generations'] !== $row['provider_generations']));
        $this->info('Reconciled '.count($rows).' UTC days; '.$mismatches.' mismatches.');

        return $mismatches === 0 ? self::SUCCESS : self::FAILURE;
    }
}
