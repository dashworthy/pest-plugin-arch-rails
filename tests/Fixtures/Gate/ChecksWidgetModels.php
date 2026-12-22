<?php

namespace Dashworthy\PestPluginArchRails\Tests\Fixtures\Gate;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class ChecksWidgetModels
{
    public function handle(object $widget): bool
    {
        Route::can('widgets_archive', 'widget')->group(fn () => null);

        return Gate::allows('widgets_update', $widget);
    }
}
