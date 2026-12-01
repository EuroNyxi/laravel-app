<?php

namespace App\Providers;

use App\Skills\SkillLoader;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            SkillLoader::class,
            fn (): SkillLoader => new SkillLoader(SkillLoader::defaultPath()),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
