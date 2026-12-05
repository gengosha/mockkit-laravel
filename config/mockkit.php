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
    | above; set "user" to null to render a page as a guest. A state variation
    | (see below) uses the settings of its own path, then those of its page.
    |
    */

    'pages' => [
        // '/mypage' => ['auth' => ['user' => 1]],
        // '/login' => ['auth' => ['user' => null]],
    ],

    /*
    |--------------------------------------------------------------------------
    | State variations
    |--------------------------------------------------------------------------
    |
    | Extra versions of a page, such as the page with validation errors or the
    | page shown after a form is submitted. Keyed by the page path, then by the
    | state name. A state is exported to "{page path}/__state/{name}/"; list
    | that path in the sitemap of mockkit.json too, so that it shows up in
    | MockKit (states that are not in the sitemap are exported with a warning,
    | and states in the sitemap that are not defined here are errors).
    |
    | A state combines any of the following, applied in this order:
    |
    |   - "query":    query string parameters for the page request
    |   - "session":  "errors" (field => message(s)), "error_bags" (bag =>
    |                 field => message(s)), "old" (old input) and "flash"
    |                 (any other session data) put into the session first
    |   - "callback": [Class::class, 'method'], 'Class@method' or an invokable
    |                 class, called with the request ($request) before it is
    |                 sent; it may change the application or return another
    |                 request
    |   - "submit":   really sends a request and renders the page it ends on.
    |                 "method" (POST), "uri" (the page path), "data", "headers",
    |                 "from" (the page opened first to get the CSRF token and the
    |                 session cookie; the page path by default, false to skip)
    |                 and "follow" (follow redirects; true)
    |
    | A state can also override the login user with "auth", like "pages".
    |
    */

    'states' => [
        // '/register' => [
        //     'validation-error' => [
        //         'session' => [
        //             'errors' => ['email' => 'The email must be a valid email address.'],
        //             'old' => ['name' => 'Taro Yamada', 'email' => 'invalid'],
        //         ],
        //     ],
        //     'submitted' => [
        //         'submit' => [
        //             'data' => ['name' => 'Taro Yamada', 'email' => 'taro@example.com'],
        //         ],
        //     ],
        // ],
        // '/users' => [
        //     'page-2' => ['query' => ['page' => 2]],
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Development
    |--------------------------------------------------------------------------
    |
    | `mockkit dev` shows the application through the MockKit viewer, which
    | proxies requests to the application server. With "viewer_origin", in the
    | "local" environment only, URLs and redirects are built for the viewer's
    | address (sent in the X-MockKit-Origin header) instead of the application
    | server's, so that links stay inside the viewer.
    |
    | The header is only trusted when the viewer runs on localhost, a
    | subdomain of localhost or a loopback address. If you run the viewer on
    | another host (`mockkit dev --host`), add that host to "allowed_hosts";
    | wildcards such as "*.example.test" are accepted.
    |
    */

    'dev' => [
        'viewer_origin' => true,
        'allowed_hosts' => [],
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
    | Symbolically linked directories, such as public/storage created by
    | `php artisan storage:link`, are skipped with a warning: they often hold
    | uploaded files that should not be published. Set "follow_symlinks" to
    | true to copy them too.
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
        'follow_symlinks' => false,
    ],

];
