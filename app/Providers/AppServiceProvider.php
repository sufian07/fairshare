<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Hidden queries, misspelt attributes and silently dropped values are errors.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
