<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Access;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        ResetPassword::createUrlUsing(fn (User $user, string $token) => route('password.reset', [
            'token' => $token, 'email' => $user->email, 'academy' => config('orange360.branch'),
        ]));
        Gate::define('administration', fn (User $user) => Access::leads($user));
        Gate::define('super-admin', fn (User $user) => $user->role === 'super_admin');

        foreach (['orange-login' => 10, 'orange-link' => 5, 'orange-reset' => 10] as $name => $limit) {
            RateLimiter::for($name, function (Request $request) use ($name, $limit) {
                $email = $request->input('email');
                $account = is_string($email) ? Str::lower(Str::limit($email, 255, '')) : '';

                return [
                    Limit::perMinute(180)->by($name.'|network|'.$request->ip()),
                    Limit::perMinute($limit)->by($name.'|account|'.$account.'|'.$request->ip()),
                ];
            });
        }
    }
}
