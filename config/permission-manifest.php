<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Guard
    |--------------------------------------------------------------------------
    |
    | The guard every permission and role in this manifest belongs to.
    | Multiple guards are planned for a later release.
    |
    */

    'guard' => 'web',

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    |
    | Every permission your code checks by name (route `permission:`
    | middleware, @can, Gate::allows, $user->can). These are created on
    | apply and, when locking is enabled, cannot be renamed or deleted
    | outside the manifest.
    |
    */

    'permissions' => [
        // 'posts-view',
        // 'posts-edit',
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    |
    | Default grants per role. Use '*' to give a role every permission.
    | Grants added by admins through your UI are never revoked by apply,
    | only grants this manifest owns.
    |
    */

    'roles' => [
        // 'admin' => '*',
        // 'editor' => ['posts-view', 'posts-edit'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Lock manifest permissions
    |--------------------------------------------------------------------------
    |
    | When true, renaming or deleting a permission listed above throws an
    | exception, so a UI action can't turn a gated screen into a 403.
    |
    */

    'lock_manifest_permissions' => true,

    /*
    |--------------------------------------------------------------------------
    | Drift strategy
    |--------------------------------------------------------------------------
    |
    | What apply does when an admin revoked a grant the manifest owns:
    | 'report'  - leave it revoked and list it as drift (default)
    | 'restore' - grant it again
    |
    */

    'drift' => 'report',

    /*
    |--------------------------------------------------------------------------
    | Scan
    |--------------------------------------------------------------------------
    |
    | Used by permission-manifest:scan.
    | 'views'  - directories to search for Blade files. null means
    |            resource_path('views').
    | 'ignore' - names checked with @can or can: that are not permissions,
    |            for example abilities from a package. Abilities defined
    |            with Gate::define() are ignored automatically.
    |
    */

    'scan' => [
        'views' => null,
        'ignore' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | State table
    |--------------------------------------------------------------------------
    |
    | Stores the last-applied grants, so apply can tell manifest-owned
    | grants apart from grants made through the UI.
    |
    */

    'table' => 'permission_manifest_state',

];
