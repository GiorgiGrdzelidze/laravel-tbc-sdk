<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk;

use GiorgiGrdzelidze\TbcSdk\Auth\TokenManager;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Http\HttpClient;
use GiorgiGrdzelidze\TbcSdk\Support\ClientCredentials;
use GiorgiGrdzelidze\TbcSdk\Support\TbcConfig;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the TBC SDK services and publishes the config file.
 */
final class TbcSdkServiceProvider extends ServiceProvider
{
    /**
     * Register SDK services into the container.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/tbc-sdk.php', 'tbc-sdk');

        $this->app->singleton(TbcConfig::class, static fn (): TbcConfig => TbcConfig::fromArray((array) config('tbc-sdk')));

        $this->app->singleton(ClientCredentials::class, static fn (): ClientCredentials => ClientCredentials::fromArray((array) config('tbc-sdk')));

        $this->app->singleton(TokenManager::class, static function (Application $app): TokenManager {
            $config = $app->make(TbcConfig::class);
            $store = $config->cacheStore;

            return new TokenManager(
                cache: static fn (): CacheRepository => $store === null
                    ? $app->make(CacheRepository::class)
                    : $app->make(CacheFactory::class)->store($store),
                http: $app->make(Factory::class),
                config: $config,
                credentials: $app->make(ClientCredentials::class),
            );
        });

        $this->app->singleton(HttpClient::class, static fn (Application $app): HttpClient => new HttpClient(
            http: $app->make(Factory::class),
            tokens: $app->make(TokenManager::class),
            config: $app->make(TbcConfig::class),
        ));

        $this->app->alias(HttpClient::class, HttpClientContract::class);

        $this->app->singleton(TbcClient::class, static fn (Application $app): TbcClient => new TbcClient(
            http: $app->make(HttpClientContract::class),
            config: $app->make(TbcConfig::class),
        ));

        $this->app->alias(TbcClient::class, 'tbc');
    }

    /**
     * Publish the config file.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/tbc-sdk.php' => config_path('tbc-sdk.php'),
            ], 'tbc-sdk-config');
        }
    }
}
