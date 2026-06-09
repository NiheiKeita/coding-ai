<?php

namespace App\Providers;

use App\Services\Claude\ClaudeCredentials;
use App\Services\Docker\DockerRunner;
use App\Services\Git\ReferenceRepoManager;
use App\Services\GitHub\GitHubService;
use App\Services\Planner\PlannerPromptBuilder;
use App\Services\Workspace\WorkspaceManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(DockerRunner::class, fn () => new DockerRunner(
            binary: config('hermes.docker.binary'),
        ));

        $this->app->singleton(PlannerPromptBuilder::class, fn () => new PlannerPromptBuilder(
            historyLimit: config('hermes.planner_history_limit'),
        ));

        $this->app->singleton(ClaudeCredentials::class, fn () => new ClaudeCredentials(
            claudeHome: config('hermes.docker.claude_home'),
            keychainService: config('hermes.docker.claude_keychain_service'),
        ));

        $this->app->singleton(ReferenceRepoManager::class, fn () => new ReferenceRepoManager(
            reposPath: config('hermes.paths.repos'),
            githubToken: config('hermes.tokens.github'),
        ));

        $this->app->singleton(WorkspaceManager::class, fn () => new WorkspaceManager(
            workPath: config('hermes.paths.work'),
        ));

        $this->app->singleton(GitHubService::class, fn () => new GitHubService(
            token: config('hermes.tokens.github'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
