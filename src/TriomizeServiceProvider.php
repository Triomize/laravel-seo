<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Triomize\LaravelSeo\Console\AnalyzeCommand;
use Triomize\LaravelSeo\Console\AuditCommand;
use Triomize\LaravelSeo\Console\IndexNowCommand;
use Triomize\LaravelSeo\Console\LlmsCommand;
use Triomize\LaravelSeo\Support\ModelContextBuilder;
use Triomize\LaravelSeo\Support\RobotsSource;

class TriomizeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/triomize.php', 'triomize');

        $this->app->singleton(Engine::class, function (Application $app): Engine {
            return new Engine(disabled: (array) $app['config']->get('triomize.checks.disabled', []));
        });

        $this->app->singleton(RobotsSource::class, function (Application $app): RobotsSource {
            $config = $app['config'];

            return new RobotsSource(
                (array) $config->get('triomize.robots', []),
                $this->siteUrl($app),
                $app->make(CacheRepository::class),
                $app->publicPath(),
                (string) $config->get('triomize.http.user_agent', 'TriomizeBot/1.0'),
            );
        });

        $this->app->singleton(ModelContextBuilder::class, function (Application $app): ModelContextBuilder {
            return new ModelContextBuilder(
                (array) $app['config']->get('triomize', []),
                $app->make(RobotsSource::class),
                $app->publicPath(),
                (string) $app['config']->get('app.url', ''),
                (string) $app['config']->get('app.name', ''),
            );
        });

        $this->app->singleton(Triomize::class, function (Application $app): Triomize {
            return new Triomize(
                (array) $app['config']->get('triomize', []),
                $app->make(Engine::class),
                $app->make(ModelContextBuilder::class),
                $app->make(RobotsSource::class),
                $app->make(CacheRepository::class),
            );
        });

        $this->app->alias(Triomize::class, 'triomize');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'triomize');

        Blade::componentNamespace('Triomize\\LaravelSeo\\View\\Components', 'triomize');

        Blade::directive('triomizeSchema', static fn (string $expression): string => "<?php echo app(\\Triomize\\LaravelSeo\\Triomize::class)->schemaFor({$expression}); ?>");

        if ($this->app['config']->get('triomize.database.auto_migrate', false)) {
            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        }

        if ($this->app['config']->get('triomize.routes.enabled', true) && ! $this->app->routesAreCached()) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([AuditCommand::class, AnalyzeCommand::class, IndexNowCommand::class, LlmsCommand::class]);
            $this->registerPublishing();
        }
    }

    private function registerPublishing(): void
    {
        $this->publishes([
            __DIR__ . '/../config/triomize.php' => config_path('triomize.php'),
        ], 'triomize-config');

        $this->publishes([
            __DIR__ . '/../database/migrations/create_triomize_analyses_table.php' => $this->migrationPath(),
        ], 'triomize-migrations');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/triomize'),
        ], 'triomize-views');

        $this->publishes([
            __DIR__ . '/../resources/css' => public_path('vendor/triomize/css'),
            __DIR__ . '/../resources/js' => public_path('vendor/triomize/js'),
        ], 'triomize-assets');
    }

    /**
     * Timestamped destination so the migration sorts after existing ones, without duplicating a previous publish.
     */
    private function migrationPath(): string
    {
        $dir = database_path('migrations');

        foreach (glob($dir . '/*_create_triomize_analyses_table.php') ?: [] as $existing) {
            return $existing;
        }

        return $dir . '/' . date('Y_m_d_His') . '_create_triomize_analyses_table.php';
    }

    private function siteUrl(Application $app): ?string
    {
        $url = $app['config']->get('triomize.site.url') ?: $app['config']->get('app.url');

        return $url ? rtrim((string) $url, '/') : null;
    }

    /**
     * @return list<string>
     */
    public function provides(): array
    {
        return [Engine::class, Triomize::class, 'triomize'];
    }
}
