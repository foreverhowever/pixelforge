<?php

namespace Tests\Feature;

use App\Jobs\PollGeneration;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Services\GenerationBilling;
use App\Services\PixelforgeClient;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GenerationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function pricing(): array
    {
        return ['rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
            'tokens' => ['characters_per_text_token' => 4, 'text_token_variance' => 0.15, 'per_reference_image' => 765,
                'output' => ['low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420], 'medium' => ['1024x1024' => 1100], 'high' => ['1536x1024' => 6450]],
                'reasoning' => ['low' => ['min' => 0, 'max' => 500], 'medium' => ['min' => 200, 'max' => 2000], 'high' => ['min' => 1000, 'max' => 8000]]]];
    }

    private function input(): array
    {
        return ['request_id' => (string) Str::uuid(), 'prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high', 'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png']];
    }

    private function fakePricing(): void
    {
        Http::preventStrayRequests();
        Http::fake(['pixelforge.promptedit.dev/v1/pricing' => Http::response($this->pricing())]);
    }

    private function reserve(User $user): Generation
    {
        return app(GenerationBilling::class)->reserve($user, $this->input(), ['estimated_charge' => 400_000_000, 'maximum_charge' => 467_343_750, 'rates' => $this->pricing()['rates']]);
    }

    private function providerData(Generation $generation, string $status = 'succeeded'): array
    {
        return [
            'id' => 'gen_'.$generation->id, 'status' => $status, 'rates' => $this->pricing()['rates'],
            'created_at' => '2026-11-25T23:59:58Z', 'completed_at' => in_array($status, ['succeeded', 'failed']) ? '2026-11-26T00:00:04Z' : null,
            'metadata' => ['request_id' => $generation->request_id],
            'usage' => $status === 'succeeded' ? ['input_text_tokens' => 115, 'input_image_tokens' => 1530, 'output_tokens' => 6450, 'reasoning_tokens' => 8000] : null,
            'image_url' => $status === 'succeeded' ? 'https://pixelforge.promptedit.dev/images/example.png' : null,
            'image_url_expires_at' => null, 'error' => $status === 'failed' ? ['message' => 'Generation failed.'] : null,
        ];
    }

    private function webhook(array $data, string $eventId = 'evt_example', ?int $timestamp = null): TestResponse
    {
        config(['services.pixelforge.webhook_secret' => 'whsec_test']);
        $body = json_encode(['id' => $eventId, 'type' => 'generation.'.$data['status'], 'data' => ['object' => $data]], JSON_THROW_ON_ERROR);
        $timestamp ??= time();

        return $this->call('POST', '/webhooks/pixelforge', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_PIXELFORGE_SIGNATURE' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test')], $body);
    }

    public function test_quote_includes_all_tokens_markup_and_maximum_reservation(): void
    {
        $this->fakePricing();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/generations/quote', $this->input())->assertOk()->assertJsonPath('estimated_charge', 412_562_500)->assertJsonPath('maximum_charge', 467_343_750);

        Http::assertSentCount(1);
        $this->assertDatabaseCount('generations', 0);
    }

    public function test_submission_reserves_credits_once_and_dispatches_a_job(): void
    {
        $this->fakePricing();
        Queue::fake([SubmitGeneration::class]);
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $input = $this->input();

        $this->actingAs($user)->post('/generations', $input)->assertRedirect('/generations');
        $this->post('/generations', $input)->assertRedirect('/generations');

        $this->assertDatabaseCount('generations', 1);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertSame(532_656_250, $user->fresh()->credit_balance);
        Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generationId === Generation::query()->first()->id);
    }

    public function test_insufficient_balance_blocks_submission_without_charging(): void
    {
        $this->fakePricing();
        Queue::fake([SubmitGeneration::class]);
        $user = User::factory()->create(['credit_balance' => 400_000_000]);

        $this->actingAs($user)->post('/generations', $this->input())->assertSessionHasErrors(['prompt' => 'Not enough credits for the reservation. Buy credits first.']);

        $this->assertDatabaseCount('generations', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
        Queue::assertNothingPushed();
    }

    public function test_duplicate_and_late_webhooks_do_not_regress_or_charge_twice(): void
    {
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        $data = $this->providerData($generation);

        $this->webhook($data)->assertNoContent();
        $this->webhook($data)->assertNoContent();
        $this->webhook($this->providerData($generation, 'processing'), 'evt_late')->assertNoContent();
        app(GenerationBilling::class)->apply($generation, $data);

        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'succeeded', 'provider_cost' => 373_875_000, 'actual_charge' => 467_343_750]);
        $this->assertDatabaseCount('webhook_events', 2);
        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertSame(532_656_250, $user->fresh()->credit_balance);
    }

    public function test_failure_releases_full_reservation_once(): void
    {
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);

        $this->webhook($this->providerData($generation, 'failed'))->assertNoContent();
        $this->webhook($this->providerData($generation, 'processing'), 'evt_late')->assertNoContent();

        $this->assertSame(1_000_000_000, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'failed', 'provider_cost' => 0, 'actual_charge' => 0]);
        $this->assertDatabaseCount('ledger_entries', 2);
    }

    public function test_settlement_returns_unused_reserved_credits(): void
    {
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        $data = $this->providerData($generation);
        $data['usage']['reasoning_tokens'] = 1000;

        $this->webhook($data)->assertNoContent();

        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'provider_cost' => 286_375_000, 'actual_charge' => 357_968_750]);
        $this->assertSame(642_031_250, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('ledger_entries', ['generation_id' => $generation->id, 'action' => 'settled', 'balance_change' => 109_375_000]);
    }

    public function test_invalid_and_stale_signatures_are_rejected_without_recording(): void
    {
        config(['services.pixelforge.webhook_secret' => 'whsec_test']);
        $generation = Generation::factory()->create();

        $this->postJson('/webhooks/pixelforge', ['id' => 'evt_forged'])->assertBadRequest();
        $this->webhook($this->providerData($generation), 'evt_old', time() - 301)->assertBadRequest();
        $this->webhook($this->providerData($generation), 'evt_future', time() + 301)->assertBadRequest();

        $this->assertDatabaseCount('webhook_events', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_unknown_generation_event_is_not_acknowledged_as_processed(): void
    {
        $generation = Generation::factory()->make();
        $data = $this->providerData($generation);
        $data['metadata']['request_id'] = (string) Str::uuid();

        $this->webhook($data)->assertConflict();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_ping_is_recorded_once(): void
    {
        config(['services.pixelforge.webhook_secret' => 'whsec_test']);
        $body = json_encode(['id' => 'evt_ping', 'type' => 'ping']);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_PIXELFORGE_SIGNATURE' => 't='.time().',v1='.hash_hmac('sha256', time().'.'.$body, 'whsec_test')];

        $this->call('POST', '/webhooks/pixelforge', [], [], [], $headers, $body)->assertNoContent();
        $this->call('POST', '/webhooks/pixelforge', [], [], [], $headers, $body)->assertNoContent();

        $this->assertDatabaseCount('webhook_events', 1);
    }

    public function test_submission_response_cannot_regress_an_early_success_webhook(): void
    {
        Queue::fake([PollGeneration::class]);
        Http::preventStrayRequests();
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        Http::fake(['pixelforge.promptedit.dev/v1/generations' => function ($request) use ($generation) {
            $this->webhook($this->providerData($generation))->assertNoContent();

            return Http::response($this->providerData($generation, 'queued'), 202);
        }]);

        (new SubmitGeneration($generation->id))->handle(app(PixelforgeClient::class), app(GenerationBilling::class));

        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'succeeded']);
        $this->assertDatabaseCount('ledger_entries', 2);
        Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', $generation->request_id) && $request['metadata']['request_id'] === $generation->request_id);
        Queue::assertPushed(PollGeneration::class);
    }

    #[TestWith(['content_policy_violation', 400])]
    #[TestWith(['daily_limit_exceeded', 429])]
    #[TestWith(['invalid_api_key', 401])]
    public function test_permanent_rejection_releases_credits(string $code, int $status): void
    {
        Http::preventStrayRequests();
        Http::fake(['pixelforge.promptedit.dev/v1/generations' => Http::response(['error' => ['code' => $code]], $status)]);
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);

        (new SubmitGeneration($generation->id))->handle(app(PixelforgeClient::class), app(GenerationBilling::class));

        $this->assertSame(1_000_000_000, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'failed', 'actual_charge' => 0]);
        Http::assertSentCount(1);
    }

    public function test_rate_limit_respects_retry_after_without_releasing_reservation(): void
    {
        Http::preventStrayRequests();
        Http::fake(['pixelforge.promptedit.dev/v1/generations' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '45'])]);
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        $job = new SubmitGeneration($generation->id);
        $job->withFakeQueueInteractions();

        $job->handle(app(PixelforgeClient::class), app(GenerationBilling::class));

        $job->assertReleased(45);
        $this->assertSame(532_656_250, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'queued']);
        Http::assertSentCount(1);
    }

    public function test_unknown_submission_outcome_keeps_credits_reserved_after_retry_limit(): void
    {
        Http::preventStrayRequests();
        Http::fake(['pixelforge.promptedit.dev/v1/generations' => Http::failedConnection()]);
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        $generation->forceFill(['submission_attempts' => 4])->save();
        $job = new SubmitGeneration($generation->id);
        $job->withFakeQueueInteractions();

        $job->handle(app(PixelforgeClient::class), app(GenerationBilling::class));

        $job->assertNotReleased();
        $this->assertSame(532_656_250, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'queued', 'submission_attempts' => 5]);
        Http::assertSentCount(1);
    }

    public function test_background_confirmation_waits_then_reuses_the_original_idempotency_key(): void
    {
        $generation = $this->reserve(User::factory()->create(['credit_balance' => 1_000_000_000]));
        $generation->forceFill(['submission_attempts' => 5])->save();
        Http::preventStrayRequests();
        Http::fake(['pixelforge.promptedit.dev/v1/generations' => Http::response($this->providerData($generation), 202)]);
        Queue::fake();
        $job = new SubmitGeneration($generation->id);
        $client = app(PixelforgeClient::class);
        $billing = app(GenerationBilling::class);

        $job->handle($client, $billing);
        Http::assertNothingSent();

        $this->travel(5)->minutes();
        $job->handle($client, $billing);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', $generation->request_id));
        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'succeeded', 'submission_attempts' => 6]);
    }

    public function test_final_background_attempt_keeps_the_hold_when_confirmation_is_rate_limited(): void
    {
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        $generation->forceFill(['submission_attempts' => 7])->save();
        $this->travel(15)->minutes();
        Http::preventStrayRequests();
        Http::fake(['pixelforge.promptedit.dev/v1/generations' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429)]);
        $job = new SubmitGeneration($generation->id);

        $job->handle(app(PixelforgeClient::class), app(GenerationBilling::class));
        $this->travel(20)->minutes();
        $job->handle(app(PixelforgeClient::class), app(GenerationBilling::class));

        Http::assertSentCount(1);
        $this->assertSame(532_656_250, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'queued', 'submission_attempts' => 8]);
    }

    public function test_manual_confirmation_is_available_after_background_attempts_are_exhausted(): void
    {
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        $generation->forceFill(['submission_attempts' => 8])->save();
        Queue::fake();

        $this->actingAs($user)->from(route('generations.index'))->post(route('generations.retry', $generation))
            ->assertRedirectToRoute('generations.index');

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->generationId === $generation->id);
        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'request_id' => $generation->request_id, 'submission_attempts' => 0]);
        $this->assertSame(532_656_250, $user->fresh()->credit_balance);
    }

    public function test_polling_settles_a_generation_without_webhooks(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        $generation->forceFill(['provider_id' => 'gen_'.$generation->id])->save();
        Http::fake(['pixelforge.promptedit.dev/v1/generations/'.$generation->provider_id => Http::response($this->providerData($generation))]);

        (new PollGeneration($generation->id))->handle(app(PixelforgeClient::class), app(GenerationBilling::class));

        $this->assertDatabaseHas('generations', ['id' => $generation->id, 'status' => 'succeeded', 'actual_charge' => 467_343_750]);
        Http::assertSentCount(1);
    }

    public function test_purchases_are_idempotent_and_cannot_assign_admin(): void
    {
        $user = User::factory()->create();
        $input = ['amount' => 5, 'request_id' => (string) Str::uuid(), 'is_admin' => true, 'credit_balance' => 999_000_000_000];

        $this->actingAs($user)->post('/credits', $input)->assertRedirect();
        $this->post('/credits', $input)->assertRedirect();

        $this->assertSame(5_000_000_000, $user->fresh()->credit_balance);
        $this->assertFalse($user->fresh()->is_admin);
        $this->assertDatabaseCount('ledger_entries', 1);
    }

    public function test_user_history_and_ledger_do_not_include_another_users_records(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $this->reserve($other);

        $this->actingAs($user)->get('/generations')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Generations/Index')->has('generations.data', 0));
        $this->get('/usage')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Ledger/Index')->has('entries.data', 0));
        $this->get('/dashboard?view=admin')->assertForbidden();
    }

    public function test_admin_report_defaults_to_the_current_utc_month_through_today(): void
    {
        $this->travelTo(Carbon::parse('2026-11-26 12:00:00', 'UTC'));
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->component('AppUsage/Index')
            ->where('filters.from', '2026-11-01')
            ->where('filters.to', '2026-11-26'));
    }

    public function test_admin_report_groups_by_completion_day_and_has_personal_switch(): void
    {
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $admin = User::factory()->create(['is_admin' => true]);
        $generation = $this->reserve($user);
        app(GenerationBilling::class)->apply($generation, $this->providerData($generation));

        $this->actingAs($admin)->get('/dashboard?from=2026-11-26&to=2026-11-26')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AppUsage/Index')->where('summary.charged', 467_343_750)->where('summary.provider_cost', 373_875_000)->where('summary.profit', 93_468_750)->where('daily.0.date', '2026-11-26')->where('byUser.0.user.id', $user->id));
        $this->get('/dashboard?view=personal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard')->where('summary.generations', 0));
    }

    public function test_reconciliation_compares_exact_costs_and_generation_counts(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        app(GenerationBilling::class)->apply($generation, $this->providerData($generation));
        Http::fake(['pixelforge.promptedit.dev/v1/usage*' => Http::response(['data' => [['date' => '2026-11-26', 'cost_usd' => '0.373875000', 'generations' => 1]]])]);

        $this->artisan('pixelforge:reconcile', ['--from' => '2026-11-26', '--to' => '2026-11-26'])->assertSuccessful();

        $this->assertSame(0, Cache::get('pixelforge.reconciliation')['days'][0]['difference']);
        Http::assertSentCount(1);
    }

    public function test_fractional_nanodollar_markup_uses_half_up_rounding(): void
    {
        $this->assertSame(1, PixelforgeClient::charge(1));
        $this->assertSame(3, PixelforgeClient::charge(2));
        $this->assertSame('0.000000003', PixelforgeClient::dollars(3));
    }

    public function test_invalid_generation_options_are_rejected_without_provider_calls(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $input = [...$this->input(), 'size' => '1x1', 'quality' => 'ultra', 'reference_images' => ['file:///etc/passwd']];

        $this->actingAs($user)->postJson('/generations', $input)->assertUnprocessable()->assertJsonValidationErrors(['size', 'quality', 'reference_images.0']);

        $this->assertDatabaseCount('generations', 0);
        Http::assertNothingSent();
    }

    public function test_guests_cannot_generate_or_buy_credits(): void
    {
        $this->post('/generations', $this->input())->assertRedirect('/login');
        $this->post('/credits', ['amount' => 5])->assertRedirect('/login');
    }

    public function test_account_deletion_preserves_billing_history(): void
    {
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $this->reserve($user);

        $this->actingAs($user)->delete('/user', ['password' => 'password'])
            ->assertSessionHasErrorsIn('deleteUser', ['password' => 'This account has billing history and cannot be deleted. Please contact an administrator.']);

        $this->assertModelExists($user);
        $this->assertDatabaseCount('ledger_entries', 1);
    }

    public function test_another_user_cannot_retry_an_uncertain_submission(): void
    {
        Queue::fake([SubmitGeneration::class]);
        $generation = Generation::factory()->create(['submission_attempts' => 5]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/generations/'.$generation->id.'/retry')->assertForbidden();

        Queue::assertNothingPushed();
        $this->assertSame(5, $generation->fresh()->submission_attempts);
    }

    public function test_reusing_a_submission_id_with_different_parameters_is_rejected(): void
    {
        $this->fakePricing();
        Queue::fake([SubmitGeneration::class]);
        $user = User::factory()->create(['credit_balance' => 1_000_000_000]);
        $generation = $this->reserve($user);
        $input = [...$this->input(), 'request_id' => $generation->request_id, 'prompt' => 'A different prompt'];

        $this->actingAs($user)->post('/generations', $input)->assertSessionHasErrors('prompt');

        $this->assertDatabaseCount('generations', 1);
        $this->assertDatabaseCount('ledger_entries', 1);
        Queue::assertNothingPushed();
    }
}
