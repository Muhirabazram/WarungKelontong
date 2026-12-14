<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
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
        Blade::directive('rupiah', fn ($nilai) => "<?php echo e(\\App\\Support\\Format::rupiah({$nilai})); ?>");
        Blade::directive('waktu', fn ($iso) => "<?php echo e(\\App\\Support\\Format::waktu({$iso})); ?>");
    }
}
