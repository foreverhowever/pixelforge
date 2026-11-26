<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\GenerationBilling;
use App\Services\PixelforgeClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;

class PollGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 20;

    public int $uniqueFor = 90;

    public array $backoff = [15, 30, 60, 120];

    public function __construct(public int $generationId) {}

    public function uniqueId(): string
    {
        return (string) $this->generationId;
    }

    public function middleware(): array
    {
        return [new RateLimited('pixelforge-polling')];
    }

    public function handle(PixelforgeClient $client, GenerationBilling $billing): void
    {
        $generation = Generation::query()->findOrFail($this->generationId);
        if ($generation->isFinished() || $generation->provider_id === null) {
            return;
        }
        $response = $client->retrieve($generation->provider_id);
        if ($response->status() === 429) {
            $this->release(max(15, (int) $response->header('Retry-After')));

            return;
        }
        $billing->apply($generation, $response->throw()->json());
    }
}
