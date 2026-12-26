<?php

namespace App\Providers;

use App\Http\Middleware\OfficeOrDemo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Hidden queries, misspelt attributes and silently dropped values are errors.
        Model::shouldBeStrict(! $this->app->isProduction());

        // The board's updates go to Livewire's own address, which must check the same thing.
        Livewire::addPersistentMiddleware(OfficeOrDemo::class);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->bearerToken() ?? $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }
}
