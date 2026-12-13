<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Identity\Models\UserSession;
use App\Domains\Identity\Policies\UserSessionPolicy;
use App\Shared\Money\MoneyMathService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MoneyMathService::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::policy(UserSession::class, UserSessionPolicy::class);
    }
}
