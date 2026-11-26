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

    public const QUICK_ATTEMPTS = 5;

    public const MAX_ATTEMPTS = 8;

    private const UNCONFIRMED = 'Submission could not be confirmed. Credits remain reserved until the provider confirms the result.';

    public int $tries = self::QUICK_ATTEMPTS;

    public int $timeout = 20;

    public int $uniqueFor = 600;

    public function __construct(public int $generationId) {}

    public function uniqueId(): string
    {
        return (string) $this->generationId;
    }

    public static function canAttempt(Generation $generation): bool
    {
        $attempts = $generation->submission_attempts;

        return $generation->status === 'queued' && $generation->provider_id === null
            && $attempts < self::MAX_ATTEMPTS
            && ($attempts < self::QUICK_ATTEMPTS
                || $generation->updated_at->lte(now()->subMinutes(5 * ($attempts - self::QUICK_ATTEMPTS + 1))));
    }

    public function handle(PixelforgeClient $client, GenerationBilling $billing): void
    {
        $generation = Generation::query()->findOrFail($this->generationId);
        if (! self::canAttempt($generation)) {
            return;
        }
        $unconfirmed = $generation->submission_attempts >= self::QUICK_ATTEMPTS
            || str_starts_with($generation->error ?? '', 'Submission could not be confirmed.');
        $generation->increment('submission_attempts');
        try {
            $response = $client->submit($generation);
        } catch (ConnectionException) {
            $this->deferConfirmation($generation);

            return;
        }
        if ($response->successful()) {
            $billing->apply($generation, $response->json());
            PollGeneration::dispatch($generation->id)->delay(now()->addSeconds(15));

            return;
        }
        $code = $response->json('error.code');
        $retryAfter = (int) $response->header('Retry-After');
        $busy = in_array($code, ['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded'], true);
        if ($unconfirmed || ($response->serverError() && ! $busy)) {
            $this->deferConfirmation($generation, $retryAfter);

            return;
        }

        $message = match ($code) {
            'content_policy_violation' => 'The provider rejected this prompt. Try a different prompt.',
            'daily_limit_exceeded' => 'The provider daily quota has been reached. Please try tomorrow.',
            'invalid_api_key' => 'The image provider is not configured correctly. Please contact an administrator.',
            default => 'The provider could not accept this generation. Please try again.',
        };
        if ($busy) {
            if ($generation->submission_attempts < self::QUICK_ATTEMPTS) {
                Generation::query()->whereKey($generation->id)->whereNull('provider_id')->where('status', 'queued')
                    ->update(['error' => 'The provider is busy. Retrying automatically.']);
                $this->release(max($retryAfter, 2 ** $generation->submission_attempts));
            } else {
                $billing->reject($generation, $message);
            }

            return;
        }
        $billing->reject($generation, $message);
    }

    private function deferConfirmation(Generation $generation, int $retryAfter = 0): void
    {
        Generation::query()->whereKey($generation->id)->whereNull('provider_id')->where('status', 'queued')
            ->update(['error' => self::UNCONFIRMED]);

        if ($generation->submission_attempts < self::QUICK_ATTEMPTS) {
            $this->release(max($retryAfter, 10 * $generation->submission_attempts));
        }
    }
}
