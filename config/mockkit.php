<?php

return [

    /*
    |--------------------------------------------------------------------------
    | MockKit manifest
    |--------------------------------------------------------------------------
    |
    | Path to mockkit.json. Its "sitemap" is the list of pages to export, and
    | its "build.distDir" is the output directory. The directory that holds
    | mockkit.json is treated as the project root.
    |
    */

    'manifest' => base_path('mockkit.json'),

    /*
    |--------------------------------------------------------------------------
    | Output directory
    |--------------------------------------------------------------------------
    |
    | Overrides "build.distDir" of mockkit.json. Relative paths are resolved
    | from the project root. The directory must be inside the project root and
    | is emptied before each export.
    |
    */

    'output' => null,

    /*
    |--------------------------------------------------------------------------
    | Render URL
    |--------------------------------------------------------------------------
    |
    | Pages are rendered as if the application were served from this URL, and
    | the origin is then stripped from the output so that every URL becomes
    | root-relative. Use a host that does not appear anywhere else.
    |
    */

    'render_url' => 'http://mockkit.localhost',

    /*
    |--------------------------------------------------------------------------
    | Extra paths and exclusions
    |--------------------------------------------------------------------------
    |
    | "paths" are exported in addition to the sitemap (for example, pages that
    | are linked from the sitemap pages). "exclude" accepts wildcards such as
    | "/admin/*".
    |
    */

    'paths' => [
        // '/terms',
    ],

    'exclude' => [
        // '/admin/*',
    ],

    /*
    |--------------------------------------------------------------------------
    | Side effects
    |--------------------------------------------------------------------------
    |
    | Controllers really run while exporting. A transaction is opened on each
    | of these connections (null = the default connection) and rolled back at
    | the end, and the seeders below run inside it. Mail, notifications and
    | queued jobs are faked by default.
    |
    | Run the export against a local database, never against production.
    |
    */

    'database' => [
        'transaction' => [null],
        'seeders' => [
            // Database\Seeders\MockKitDemoSeeder::class,
        ],
    ],

    'fake' => [
        'mail' => true,
        'notification' => true,
        'queue' => true,
        'event' => false,
        // true fakes every outgoing HTTP request with an empty 200 response;
        // an array is passed to Http::fake() as is.
        'http' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    |
    | The user to log in as while rendering. null renders as a guest. The user
    | may be given as:
    |
    |   - an identifier, resolved through the guard's user provider: 1
    |   - a callable: [App\MockKit\Users::class, 'demo'] or 'App\MockKit\Users@demo'
    |   - an invokable class name: App\MockKit\DemoUser::class
    |
    | Closures work too, but they make `php artisan config:cache` fail, so
    | prefer the forms above.
    |
    */

    'auth' => [
        'guard' => null,
        'user' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-page settings
    |--------------------------------------------------------------------------
    |
    | Keyed by the page path. Currently supports "auth" with the same keys as
    | above; set "user" to null to render a page as a guest.
    |
    */

    'pages' => [
        // '/mypage' => ['auth' => ['user' => 1]],
        // '/login' => ['auth' => ['user' => null]],
    ],

    /*
    |--------------------------------------------------------------------------
    | Public directory
    |--------------------------------------------------------------------------
    |
    | Files under the public directory (built assets, images, ...) are copied
    | to the output directory. "path" defaults to public_path(). "exclude"
    | accepts wildcards relative to the public directory.
    |
    */

    'public' => [
        'path' => null,
        'exclude' => [
            'index.php',
            '.htaccess',
            'web.config',
            'hot',
        ],
    ],

];
