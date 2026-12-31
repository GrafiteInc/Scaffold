<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Model Diagrams
    |--------------------------------------------------------------------------
    |
    | "composer erd" draws the tables and model relations, and the result is
    | viewable at this URI. The package is a dev dependency, so the page does
    | not exist in production. It shows the whole schema, so it's admin only.
    |
    */

    'uri' => env('LARAVEL_ERD_URI', 'laravel-erd'),

    'middleware' => ['web', 'auth', 'admin'],

];
