<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class LedgerEntryFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'idempotency_key' => (string) Str::uuid(), 'action' => 'purchase', 'balance_change' => 5_000_000_000, 'balance_after' => 5_000_000_000, 'description' => 'Simulated credit purchase'];
    }
}
