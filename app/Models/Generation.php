<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Generation extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'request_id', 'prompt', 'size', 'quality', 'reference_images', 'estimated_charge', 'reserved_charge', 'rates'];

    protected function casts(): array
    {
        return ['reference_images' => 'array', 'rates' => 'array', 'usage' => 'array', 'estimated_charge' => 'integer', 'reserved_charge' => 'integer', 'actual_charge' => 'integer', 'provider_cost' => 'integer', 'submitted_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'image_url_expires_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['succeeded', 'failed'], true);
    }
}
