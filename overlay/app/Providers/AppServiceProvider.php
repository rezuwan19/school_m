<?php

namespace App\Providers;

use App\Support\SchoolTime;
use Illuminate\Support\Facades\URL;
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
        $tz = SchoolTime::timezone();
        config(['app.timezone' => $tz]);
        date_default_timezone_set($tz);

        if (! $this->app->runningInConsole()) {
            $req = request();
            $cfVisitor = (string) $req->header('CF-Visitor', '');
            if ($req->header('X-Forwarded-Proto') === 'https' || str_contains($cfVisitor, '"https"')) {
                URL::forceScheme('https');
            }
        }
    }
}
