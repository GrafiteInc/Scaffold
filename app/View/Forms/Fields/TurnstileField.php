<?php

namespace App\View\Forms\Fields;

use Grafite\Forms\Fields\Field;
use Illuminate\Support\Facades\Blade;

/**
 * The Cloudflare Turnstile widget, or nothing while Turnstile is off. Put the
 * `turnstile` middleware on the action the form posts to. The widget's script
 * is in layouts/guest.blade.php.
 */
class TurnstileField extends Field
{
    protected static function getType()
    {
        return 'hidden';
    }

    public static function getTemplate($options)
    {
        return config('services.turnstile.enabled')
            ? Blade::render('<x-turnstile class="mt-3" data-size="flexible" />')
            : '';
    }
}
