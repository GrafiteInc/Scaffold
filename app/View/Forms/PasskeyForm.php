<?php

namespace App\View\Forms;

use Grafite\Forms\Fields\Text;
use Grafite\Forms\Forms\BaseForm;

/**
 * Names a new passkey. script-components/passkeys.js takes over the submit to
 * have the browser create it.
 */
class PasskeyForm extends BaseForm
{
    public $route = 'user.security.passkeys.store';

    public $buttons = [
        'submit' => 'Add Passkey',
    ];

    public $buttonClasses = [
        'submit' => 'btn btn-block btn-primary',
    ];

    public function fields()
    {
        return [
            Text::make('name')
                ->required()
                ->withoutLabel()
                ->placeholder('Name, such as "Work laptop"'),
        ];
    }
}
