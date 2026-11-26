<?php

use App\Jobs\PollGeneration;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function (): void {
    Generation::query()->whereIn('status', ['queued', 'processing'])->orderBy('id')->chunkById(100, function ($generations): void {
        foreach ($generations as $generation) {
            if ($generation->provider_id !== null) {
                PollGeneration::dispatch($generation->id);
            } elseif (SubmitGeneration::canAttempt($generation)) {
                SubmitGeneration::dispatch($generation->id);
            }
        }
    });
})->everyMinute()->name('pixelforge:recover-generations')->withoutOverlapping();
Schedule::command('pixelforge:reconcile')->hourly()->withoutOverlapping();
