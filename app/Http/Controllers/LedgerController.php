<?php

namespace App\Http\Controllers;

use App\Models\LedgerEntry;
use App\Services\GenerationBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LedgerController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'action' => ['nullable', 'in:purchase,reserved,settled']]);

        return Inertia::render('Ledger/Index', [
            'purchaseRequestId' => (string) Str::uuid(),
            'entries' => LedgerEntry::query()->where('user_id', $request->user()->id)
                ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', $date.' 00:00:00'))
                ->when($filters['to'] ?? null, fn ($q, $date) => $q->where('created_at', '<=', $date.' 23:59:59'))
                ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('action', $action))
                ->latest('id')->paginate(20)->withQueryString(),
            'filters' => ['from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? '', 'action' => $filters['action'] ?? ''],
        ]);
    }

    public function store(Request $request, GenerationBilling $billing): RedirectResponse
    {
        $input = $request->validate(['amount' => ['required', 'integer', Rule::in([5, 10, 25])], 'request_id' => ['required', 'uuid']]);
        $billing->purchase($request->user(), $input['amount'], $input['request_id']);

        return back()->with('message', 'Credits added. This was a simulated purchase.');
    }
}
