<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class GenerationFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'request_id' => (string) Str::uuid(), 'prompt' => 'A lighthouse at dawn', 'size' => '1024x1024', 'quality' => 'medium', 'reference_images' => [], 'status' => 'queued', 'estimated_charge' => 72_000_000, 'reserved_charge' => 90_000_000];
    }
}
