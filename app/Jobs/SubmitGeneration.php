<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\GenerationBilling;
use App\Services\PixelforgeClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;

class SubmitGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 20;

    public int $uniqueFor = 600;

    public function __construct(public int $generationId) {}

    public function uniqueId(): string
    {
        return (string) $this->generationId;
    }

    public function handle(PixelforgeClient $client, GenerationBilling $billing): void
    {
        $generation = Generation::query()->findOrFail($this->generationId);
        if ($generation->isFinished() || $generation->provider_id !== null || $generation->submission_attempts >= 5) {
            return;
        }
        $generation->increment('submission_attempts');
        try {
            $response = $client->submit($generation);
        } catch (ConnectionException) {
            Generation::query()->whereKey($generation->id)->whereNull('provider_id')->where('status', 'queued')
                ->update(['error' => 'Submission could not be confirmed. Credits remain reserved until the provider confirms the result.']);
            if ($generation->submission_attempts < 5) {
                $this->release(10 * $generation->submission_attempts);
            }

            return;
        }
        if ($response->successful()) {
            $billing->apply($generation, $response->json());
            PollGeneration::dispatch($generation->id)->delay(now()->addSeconds(15));

            return;
        }
        $code = $response->json('error.code');
        $message = match ($code) {
            'content_policy_violation' => 'The provider rejected this prompt. Try a different prompt.',
            'daily_limit_exceeded' => 'The provider daily quota has been reached. Please try tomorrow.',
            'invalid_api_key' => 'The image provider is not configured correctly. Please contact an administrator.',
            default => 'The provider could not accept this generation. Please try again.',
        };
        if (in_array($code, ['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded'], true)) {
            if ($generation->submission_attempts < 5) {
                Generation::query()->whereKey($generation->id)->whereNull('provider_id')->where('status', 'queued')
                    ->update(['error' => 'The provider is busy. Retrying automatically.']);
                $this->release(max((int) $response->header('Retry-After'), 2 ** $generation->submission_attempts));
            } else {
                $billing->reject($generation, $message);
            }

            return;
        }
        if ($response->serverError()) {
            Generation::query()->whereKey($generation->id)->whereNull('provider_id')->where('status', 'queued')
                ->update(['error' => 'Submission could not be confirmed. Credits remain reserved; retry confirmation from history.']);
            if ($generation->submission_attempts < 5) {
                $this->release(10 * $generation->submission_attempts);
            }

            return;
        }
        $billing->reject($generation, $message);
    }
}
