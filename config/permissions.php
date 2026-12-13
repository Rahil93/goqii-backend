<?php
/**
 * API access rules used by App\Middleware\JwtAuthenticationMiddleware and
 * App\Middleware\AuthorizationMiddleware (applied to the Api route prefix).
 *
 * Keys are "Controller.action" of the matched route.
 */
return [
    'Permissions' => [
        // Routes that need no token at all.
        'public' => [
            'Users.login',
            'Users.register',
            'Users.refresh',
        ],

        // Controller.action (or Controller.*) => allowed role slugs.
        // The admin role is always allowed. Unlisted routes are denied.
        'routes' => [
            'Users.index' => ['admin'],
            'Users.me'=> ['admin', 'user'],
            'Users.logout' => ['admin', 'user'],
            'Tasks.*' => ['admin', 'user'],
        ],

        // Non-admins may only use these actions on records they own.
        // The record id is taken from the first route pass param.
        'owned' => [
            'Tasks' => [
                'table' => 'Tasks',
                'field' => 'owner_id',
                'actions' => ['view', 'edit', 'delete', 'updateStatus'],
            ],
        ],
    ],
];
