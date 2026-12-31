<?php

use App\Services\ActivityService;

/*
 * --------------------------------------------------------------------------
 * Helpers for Activities
 * --------------------------------------------------------------------------
*/

if (! function_exists('activity')) {
    function activity($description, $user = null)
    {
        return app(ActivityService::class)->log($description, $user);
    }
}
