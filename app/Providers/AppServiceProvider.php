<?php

namespace App\Providers;

use App\Sandbox\DockerProcessRunner;
use App\Sandbox\SandboxProcessRunner;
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

        $this->app->bind(
            SandboxProcessRunner::class,
            DockerProcessRunner::class,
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
