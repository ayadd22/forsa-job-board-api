<?php

namespace App\Providers;

use App\Contracts\FileScannerInterface;
use App\Services\FileScanning\ClamAvFileScanner;
use Illuminate\Support\ServiceProvider;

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
        //
    }
}
