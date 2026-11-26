<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\GenerationBilling;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, GenerationBilling $billing): Response
    {
        $secret = config('services.pixelforge.webhook_secret');
        abort_unless(is_string($secret) && $secret !== '', 503);
        $parts = [];
        foreach (explode(',', (string) $request->header('Pixelforge-Signature')) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }
        $timestamp = $parts['t'] ?? '';
        $body = $request->getContent();
        abort_unless(ctype_digit($timestamp) && abs(time() - (int) $timestamp) <= 300
            && hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $secret), $parts['v1'] ?? ''), 400, 'Invalid Pixelforge signature.');
        $event = json_decode($body, true);
        abort_unless(is_array($event), 400);
        Validator::make($event, ['id' => ['required', 'string', 'max:255'], 'type' => ['required', 'in:ping,generation.processing,generation.succeeded,generation.failed']])->validate();
        DB::transaction(function () use ($event, $billing): void {
            WebhookEvent::query()->firstOrCreate(['event_id' => $event['id']], ['type' => $event['type'], 'payload' => $event]);
            $record = WebhookEvent::query()->where('event_id', $event['id'])->lockForUpdate()->firstOrFail();
            if ($record->processed_at !== null) {
                return;
            }
            if ($event['type'] !== 'ping') {
                $data = $record->payload['data']['object'] ?? [];
                Validator::make($data, [
                    'id' => ['required', 'string'], 'status' => ['required', 'in:processing,succeeded,failed'],
                    'rates' => ['required', 'array'], 'created_at' => ['required', 'date'],
                    'completed_at' => ['required_if:status,succeeded,failed', 'nullable', 'date'],
                    'usage' => ['required_if:status,succeeded', 'nullable', 'array'],
                ])->validate();
                abort_unless('generation.'.$data['status'] === $record->type, 422);
                $generation = Generation::query()->where('provider_id', $data['id'])->first();
                if ($generation === null && isset($data['metadata']['request_id'])) {
                    $generation = Generation::query()->where('request_id', $data['metadata']['request_id'])->first();
                }
                abort_unless($generation !== null, 409, 'Generation not available yet.');
                $billing->apply($generation, $data);
            }
            $record->update(['processed_at' => now()]);
        }, 3);

        return response()->noContent();
    }
}
