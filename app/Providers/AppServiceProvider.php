<?php

namespace App\Providers;

use App\Contracts\FileScannerInterface;
use App\Services\FileScanning\ClamAvFileScanner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use App\Models\Job;
use App\Observers\JobObserver;
use App\Models\Application;
use App\Observers\ApplicationObserver;
use App\Models\Company;
use App\Observers\CompanyObserver;



class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            FileScannerInterface::class,
            ClamAvFileScanner::class
        );
    }

    public function boot(): void
    {

        Job::observe(JobObserver::class);
        Application::observe(ApplicationObserver::class);
        Company::observe(CompanyObserver::class);

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)
                ->by($request->ip())
                ->response(
                    fn(Request $request, array $headers) =>
                    response()->json([
                        'message' => 'Too many login attempts. Please try again later.',
                    ], 429, $headers)
                );
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(3)
                ->by($request->ip())
                ->response(
                    fn(Request $request, array $headers) =>
                    response()->json([
                        'message' => 'Too many registration attempts. Please try again later.',
                    ], 429, $headers)
                );
        });

        RateLimiter::for('apply', function (Request $request) {
            return Limit::perMinute(5)
                ->by('user:' . $request->user()->id)
                ->response(
                    fn(Request $request, array $headers) =>
                    response()->json([
                        'message' => 'Too many application attempts. Please try again later.',
                    ], 429, $headers)
                );
        });

        RateLimiter::for('public-search', function (Request $request) {
            return Limit::perMinute(60)
                ->by($request->user()?->id ?? $request->ip())
                ->response(
                    fn(Request $request, array $headers) =>
                    response()->json([
                        'message' => 'Too many search requests. Please try again later.',
                    ], 429, $headers)
                );
        });

        RateLimiter::for('admin-operations', function (Request $request) {
            return Limit::perMinute(30)
                ->by('user:' . $request->user()->id)
                ->response(
                    fn(Request $request, array $headers) =>
                    response()->json([
                        'message' => 'Too many administrative requests. Please try again later.',
                    ], 429, $headers)
                );
        });
    }
}
