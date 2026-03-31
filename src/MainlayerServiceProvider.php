<?php

namespace Mainlayer\Laravel;

use Illuminate\Support\ServiceProvider;
use Mainlayer\Laravel\Commands\CheckSubscriptionCommand;
use Mainlayer\Laravel\Commands\MainlayerSetupCommand;
use Mainlayer\Laravel\Commands\SyncMainlayerSubscriptionsCommand;
use Mainlayer\Laravel\Middleware\RequireMainlayerPayment;

class MainlayerServiceProvider extends ServiceProvider
{
    public const VERSION = '1.0.0';

    /**
     * Register package bindings into the container.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/config/mainlayer.php',
            'mainlayer'
        );

        $this->app->singleton(MainlayerClient::class, function ($app) {
            return new MainlayerClient($app['config']['mainlayer']);
        });

        // Allow resolution via the short alias 'mainlayer'
        $this->app->alias(MainlayerClient::class, 'mainlayer');
    }

    /**
     * Bootstrap package services: publish assets, register commands and middleware.
     */
    public function boot(): void
    {
        $this->publishConfig();
        $this->publishMigrations();
        $this->registerCommands();
        $this->registerMiddleware();
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    /**
     * Publish the package configuration file.
     */
    protected function publishConfig(): void
    {
        $this->publishes([
            __DIR__ . '/config/mainlayer.php' => config_path('mainlayer.php'),
        ], 'mainlayer-config');
    }

    /**
     * Publish the database migrations.
     */
    protected function publishMigrations(): void
    {
        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'mainlayer-migrations');
    }

    /**
     * Register Artisan commands provided by this package.
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                MainlayerSetupCommand::class,
                SyncMainlayerSubscriptionsCommand::class,
                CheckSubscriptionCommand::class,
            ]);
        }
    }

    /**
     * Register the route middleware alias so developers can reference it
     * as 'mainlayer' in route definitions.
     */
    protected function registerMiddleware(): void
    {
        /** @var \Illuminate\Routing\Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('mainlayer', RequireMainlayerPayment::class);
    }

    /**
     * Return the services provided by this provider.
     */
    public function provides(): array
    {
        return [
            MainlayerClient::class,
            'mainlayer',
        ];
    }
}
