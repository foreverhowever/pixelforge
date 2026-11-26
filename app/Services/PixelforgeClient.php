<?php

namespace App\Services;

use App\Models\Generation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PixelforgeClient
{
    public function pricing(): array
    {
        return Cache::remember('pixelforge.pricing', 300, fn (): array => $this->http()->get('/pricing')->throw()->json());
    }

    public function submit(Generation $generation): Response
    {
        return $this->http()->withHeaders(['Idempotency-Key' => $generation->request_id])->post('/generations', [
            'prompt' => $generation->prompt, 'size' => $generation->size, 'quality' => $generation->quality,
            'reference_images' => $generation->reference_images, 'metadata' => ['request_id' => $generation->request_id],
        ]);
    }

    public function retrieve(string $id): Response
    {
        return $this->http()->get('/generations/'.rawurlencode($id));
    }

    public function usage(string $from, string $to): array
    {
        return $this->http()->get('/usage', ['start_date' => $from, 'end_date' => $to])->throw()->json();
    }

    public function quote(array $input): array
    {
        $pricing = $this->pricing();
        $tokens = $pricing['tokens'];
        $text = (int) ceil(mb_strlen($input['prompt']) / $tokens['characters_per_text_token']);
        $reasoning = $tokens['reasoning'][$input['quality']];
        $usage = [
            'input_text_tokens' => $text,
            'input_image_tokens' => count($input['reference_images'] ?? []) * $tokens['per_reference_image'],
            'output_tokens' => $tokens['output'][$input['quality']][$input['size']],
            'reasoning_tokens' => (int) ceil(($reasoning['min'] + $reasoning['max']) / 2),
        ];
        $estimate = self::charge(self::cost($usage, $pricing['rates']));
        $usage['input_text_tokens'] = (int) ceil($text * (1 + $tokens['text_token_variance']));
        $usage['reasoning_tokens'] = $reasoning['max'];

        return ['estimated_charge' => $estimate, 'maximum_charge' => self::charge(self::cost($usage, $pricing['rates'])), 'rates' => $pricing['rates']];
    }

    /** All stored money is integer nanodollars (1 USD = 1,000,000,000). */
    public static function cost(array $usage, array $rates): int
    {
        $cost = BigDecimal::zero();
        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $type) {
            $cost = $cost->plus(BigDecimal::of($rates[$type])->multipliedBy($usage[$type])->multipliedBy(1000));
        }

        return $cost->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    public static function charge(int $providerCost): int
    {
        return intdiv($providerCost * 5 + 2, 4);
    }

    public static function dollars(int $amount): string
    {
        return ($amount < 0 ? '-' : '').intdiv(abs($amount), 1_000_000_000).'.'.str_pad((string) (abs($amount) % 1_000_000_000), 9, '0', STR_PAD_LEFT);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.pixelforge.base_url'))->withToken((string) config('services.pixelforge.api_key'))->acceptJson()->asJson()->connectTimeout(3)->timeout(10);
    }
}
