<?php

namespace LaveroAdmin\Admin\ActivityLog;

use Illuminate\Support\ServiceProvider;

class ActivityLogServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the Activity Log extension services.
     *
     * @return void
     */
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lavero-admin-activity-log');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'lavero-admin-activity-log');

        $this->registerPublishing();

        ActivityLog::boot();
    }

    /**
     * Register publishable resources for safe customization.
     *
     * @return void
     */
    protected function registerPublishing(): void
    {
        $langPath = function_exists('lang_path')
            ? lang_path('vendor/lavero-admin-activity-log')
            : resource_path('lang/vendor/lavero-admin-activity-log');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/lavero-admin-activity-log'),
        ], 'lavero-admin-activity-log-views');

        $this->publishes([
            __DIR__.'/../resources/lang' => $langPath,
        ], 'lavero-admin-activity-log-lang');
    }
}
