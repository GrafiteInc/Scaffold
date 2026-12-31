<?php

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
|
| Permissions which pertain to roles, you can define access based on permissions
| with the permission middleware, these don't have to relative to models
|
| ex. ['middleware' => ['permission:roles.create|users']]
*/

return [
    'announcements' => [
        'create' => 'Create Announcements',
    ],

    'archives' => [
        'view' => 'View Archives',
        'restore' => 'Restore Archives',
    ],

    'roles' => [
        'create' => 'Create Roles',
        'update' => 'Update Roles',
        'delete' => 'Delete Roles',
    ],

    'users' => [
        'invite' => 'Invite Users',
        'activity' => 'View User Activity',
        'update' => 'Update Users',
        'delete' => 'Delete Users',
        'disable' => 'Disable Users',
        'password-reset' => 'Require Password Resets',
    ],

    'waitlist' => [
        'invite' => 'Invite Waitlist Signups',
        'export' => 'Export Waitlist',
        'delete' => 'Delete Waitlist Signups',
    ],

    'teams' => [
        'create' => 'Create Teams',
        'update' => 'Update Teams',
        'delete' => 'Delete Teams',
    ],
];
