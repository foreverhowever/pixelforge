<?php

namespace App\Services;

use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GenerationBilling
{
    public function reserve(User $user, array $input, array $quote): Generation
    {
        return DB::transaction(function () use ($user, $input, $quote): Generation {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = Generation::query()->where('request_id', $input['request_id'])->first();
            if ($existing !== null) {
                abort_unless($existing->user_id === $user->id, 403);
                foreach (['prompt', 'size', 'quality', 'reference_images'] as $field) {
                    if ($input[$field] !== $existing->$field) {
                        throw ValidationException::withMessages(['prompt' => 'This request was already submitted with different options. Refresh the page to start another.']);
                    }
                }

                return $existing;
            }
            if ($user->credit_balance < $quote['maximum_charge']) {
                throw ValidationException::withMessages(['prompt' => 'Not enough credits for the maximum possible charge. Buy credits first.']);
            }
            $generation = $user->generations()->create([
                ...$input, 'estimated_charge' => $quote['estimated_charge'], 'reserved_charge' => $quote['maximum_charge'], 'rates' => $quote['rates'],
            ]);
            $this->entry($user, $generation, 'reserved', -$generation->reserved_charge, 'Credits reserved for image generation');

            return $generation;
        }, 3);
    }

    public function purchase(User $user, int $dollars, string $requestId): void
    {
        DB::transaction(function () use ($user, $dollars, $requestId): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if (LedgerEntry::query()->where('idempotency_key', 'purchase:'.$user->id.':'.$requestId)->exists()) {
                return;
            }
            $this->entry($user, null, 'purchase', $dollars * 1_000_000_000, 'Simulated credit purchase', 'purchase:'.$user->id.':'.$requestId);
        }, 3);
    }

    public function apply(Generation $generation, array $data): void
    {
        DB::transaction(function () use ($generation, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($generation->user_id);
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);
            if ($generation->isFinished()) {
                return;
            }
            if ($generation->provider_id !== null && $generation->provider_id !== $data['id']) {
                throw ValidationException::withMessages(['generation' => 'Provider generation ID does not match.']);
            }
            $status = $data['status'];
            if (! in_array($status, ['queued', 'processing', 'succeeded', 'failed'], true)) {
                throw ValidationException::withMessages(['status' => 'Invalid provider status.']);
            }
            if ($generation->status === 'processing' && $status === 'queued') {
                return;
            }
            $generation->forceFill([
                'provider_id' => $data['id'], 'status' => $status, 'rates' => $data['rates'],
                'submitted_at' => $data['created_at'], 'error' => $data['error']['message'] ?? null,
            ]);
            if (in_array($status, ['succeeded', 'failed'], true)) {
                $cost = $status === 'succeeded' ? PixelforgeClient::cost($data['usage'], $data['rates']) : 0;
                $charge = PixelforgeClient::charge($cost);
                $generation->forceFill([
                    'usage' => $data['usage'] ?? null, 'provider_cost' => $cost, 'actual_charge' => $charge,
                    'image_url' => $data['image_url'] ?? null, 'image_url_expires_at' => $data['image_url_expires_at'] ?? null,
                    'completed_at' => $data['completed_at'],
                ]);
                $this->entry($user, $generation, 'settled', $generation->reserved_charge - $charge,
                    $status === 'succeeded' ? 'Generation completed; unused reservation returned' : 'Generation failed; reservation returned');
            }
            $generation->save();
        }, 3);
    }

    public function reject(Generation $generation, string $message): void
    {
        DB::transaction(function () use ($generation, $message): void {
            $user = User::query()->lockForUpdate()->findOrFail($generation->user_id);
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);
            if ($generation->isFinished() || $generation->provider_id !== null) {
                return;
            }
            $generation->forceFill(['status' => 'failed', 'error' => $message, 'actual_charge' => 0, 'provider_cost' => 0, 'completed_at' => now()])->save();
            $this->entry($user, $generation, 'settled', $generation->reserved_charge, 'Submission rejected; reservation returned');
        }, 3);
    }

    private function entry(User $user, ?Generation $generation, string $action, int $change, string $description, ?string $key = null): void
    {
        $key ??= 'generation:'.$generation->id.':'.$action;
        if (LedgerEntry::query()->where('idempotency_key', $key)->exists()) {
            return;
        }
        $user->forceFill(['credit_balance' => $user->credit_balance + $change])->save();
        LedgerEntry::query()->create([
            'user_id' => $user->id, 'generation_id' => $generation?->id, 'idempotency_key' => $key,
            'action' => $action, 'balance_change' => $change, 'balance_after' => $user->credit_balance, 'description' => $description,
        ]);
    }
}
