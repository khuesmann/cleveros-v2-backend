<?php

namespace App\Providers;

use App\Http\ResponseFactory;
use App\Models\Article;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Override response factory so response()->json() preserves zero-fraction floats
        $this->app->singleton(
            \Illuminate\Contracts\Routing\ResponseFactory::class,
            function ($app) {
                return new ResponseFactory(
                    $app[\Illuminate\Contracts\View\Factory::class],
                    $app[\Illuminate\Routing\Redirector::class]
                );
            }
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'product' => Product::class,
            'article' => Article::class,
        ]);
    }
}
