<?php

namespace App\Modules\Coach;

use App\Services\Ai\AiKeyPool;
use App\Services\Coach\AnthropicCoachModel;
use App\Services\Coach\CoachModel;
use App\Services\Coach\GeminiCoachModel;
use Illuminate\Support\ServiceProvider;

/** Only registered while the `coach` module is on (config/modules.php). */
class CoachServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One pool per request, so a chat question keeps to the key that started answering it.
        $this->app->scoped(AiKeyPool::class);

        // Whichever key staff entered: Anthropic when present, otherwise Gemini (free tier). Decided per use, so a key
        // saved a moment ago counts.
        $this->app->bind(CoachModel::class, fn ($app): CoachModel => $app->make(
            ! $app->make(AiKeyPool::class)->has('anthropic') && $app->make(AiKeyPool::class)->has('gemini') ? GeminiCoachModel::class : AnthropicCoachModel::class,
        ));
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/coach.php'));
    }
}
