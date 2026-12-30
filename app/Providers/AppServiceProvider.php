<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(\App\Services\Dicom\DicomMoveScu::class, function () {
            $config = config('dicom');

            return new \App\Services\Dicom\DicomMoveScu(
                $config['host'],
                $config['port'],
                $config['called_aet'],
                $config['calling_aet'],
                $config['move_destination_aet'],
                $config['timeout']
            );
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // if (app()->environment('production')) {
        //     URL::forceScheme('https');
        // }
    }
}
