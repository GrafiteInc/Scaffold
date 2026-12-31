<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteActionsTest extends TestCase
{
    public function test_every_route_points_at_a_method_that_exists()
    {
        $missing = collect(Route::getRoutes()->getRoutes())
            ->map->getActionName()
            ->filter(fn ($action) => str_contains($action, '@'))
            ->reject(fn ($action) => method_exists(...explode('@', $action)))
            ->values()
            ->all();

        $this->assertSame([], $missing);
    }
}
