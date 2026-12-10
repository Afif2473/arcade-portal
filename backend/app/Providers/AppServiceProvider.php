<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! app()->isProduction());

        // Per account + IP stops password guessing; per IP stops trying many accounts.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('account:'.$this->inputKey($request, 'login').'|'.$request->ip()),
            Limit::perMinute(30)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // Limited per address as well, so nobody's inbox can be flooded from many IPs.
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinutes(10, 3)->by('email:'.$this->inputKey($request, 'email')),
            Limit::perMinute(10)->by('ip:'.$request->ip()),
        ]);
    }

    private function inputKey(Request $request, string $field): string
    {
        $value = $request->input($field);

        return is_string($value) ? Str::lower(trim($value)) : '';
    }
}
