<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenerationRequest;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Services\GenerationBilling;
use App\Services\PixelforgeClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', 'in:queued,processing,succeeded,failed']]);

        return Inertia::render('Generations/Index', [
            'generations' => $request->user()->generations()->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))->latest('id')->paginate(12)->withQueryString(),
            'hasActive' => $request->user()->generations()->whereIn('status', ['queued', 'processing'])->exists(),
            'filters' => ['status' => $filters['status'] ?? ''],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Generations/Create', ['requestId' => (string) Str::uuid()]);
    }

    public function quote(StoreGenerationRequest $request, PixelforgeClient $client): JsonResponse
    {
        return response()->json($this->estimate($client, $request->validated()));
    }

    public function store(StoreGenerationRequest $request, PixelforgeClient $client, GenerationBilling $billing): RedirectResponse
    {
        $input = $request->validated();
        $generation = $billing->reserve($request->user(), $input, $this->estimate($client, $input));
        SubmitGeneration::dispatch($generation->id)->afterCommit();

        return to_route('generations.index');
    }

    public function retry(Request $request, Generation $generation): RedirectResponse
    {
        abort_unless($generation->user_id === $request->user()->id, 403);
        abort_if($generation->isFinished() || $generation->provider_id !== null || $generation->submission_attempts < 5, 409);
        $generation->forceFill(['submission_attempts' => 0, 'error' => null])->save();
        SubmitGeneration::dispatch($generation->id);

        return back();
    }

    private function estimate(PixelforgeClient $client, array $input): array
    {
        try {
            return $client->quote($input);
        } catch (ConnectionException|RequestException) {
            throw ValidationException::withMessages(['prompt' => 'Pricing is temporarily unavailable. Please try again shortly.']);
        }
    }
}
