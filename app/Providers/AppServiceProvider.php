<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('app.env') === 'production') {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Sidebar badge counts, resolved once per request instead of as
        // inline queries scattered through the layout.
        \Illuminate\Support\Facades\View::composer(
            'layouts.app',
            \App\View\Composers\NavComposer::class
        );

        // Laravel's stock paginator is Tailwind markup, and this app ships no
        // Tailwind — so every `->links()` call rendered unstyled. Point it at
        // the app's own control instead.
        \Illuminate\Pagination\Paginator::defaultView('vendor.pagination.default');
        \Illuminate\Pagination\Paginator::defaultSimpleView('vendor.pagination.default');
    }
}
