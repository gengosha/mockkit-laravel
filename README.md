# mockkit/laravel

Export a Laravel application as a static mockup and publish it with [MockKit](https://mockkit.app).

`php artisan mockkit:export` renders the pages listed in your `mockkit.json` through the application's own HTTP kernel (no web server needed) and writes them as static files: `/about` becomes `about/index.html`, URLs become root-relative, and the files in `public/` are copied next to them. `npx @mockkit/cli publish` then uploads the result.

It can also export state variations of a page, such as the form with validation errors or the page shown after submitting it.

> **Status:** pre-release (0.x). The configuration may still change between minor versions.

## Requirements

- PHP 7.3 or later
- Laravel 8 or later
- [`@mockkit/cli`](https://www.npmjs.com/package/@mockkit/cli) 0.1.0 or later (Node.js) to publish

## Getting started

```bash
composer require --dev mockkit/laravel
php artisan mockkit:install      # publishes config/mockkit.php and updates .gitignore
npx @mockkit/cli init            # creates mockkit.json; choose "Laravel" (preselected)
```

`init` fills in the Laravel defaults: output to `.mockkit/dist`, `php artisan mockkit:export` as the generate command, and `composer run dev` (or `php artisan serve`) as the development command.

List the pages to export in the `sitemap` of `mockkit.json` (excerpt below). Use concrete paths, for example `/users/1` rather than `/users/{user}`:

```json
{
  "name": "My app",
  "build": {
    "distDir": ".mockkit/dist",
    "generateCommand": "php artisan mockkit:export"
  },
  "sitemap": [
    {
      "type": "group",
      "name": "Pages",
      "content": [
        { "type": "page", "name": "Home", "path": "/" },
        { "type": "page", "name": "User detail", "path": "/users/1" }
      ]
    }
  ]
}
```

Then build the assets, export and publish:

```bash
npm run build                    # if you use Vite or Laravel Mix
npx @mockkit/cli generate        # runs php artisan mockkit:export
npx @mockkit/cli configure       # once: saves your MockKit API key
npx @mockkit/cli publish
```

## Commands

### `php artisan mockkit:export`

| Option        | Description                                                         |
| ------------- | ------------------------------------------------------------------- |
| `--path=*`    | Export only these paths                                             |
| `--output=`   | Output directory (defaults to `build.distDir` in `mockkit.json`)    |
| `--dry-run`   | List the files that would be written without writing anything      |
| `--strict`    | Treat warnings as errors                                            |

The command exits with 1 if any page fails (for example, responds with 404 or 500).

The output directory must be inside the project root (the directory of `mockkit.json`). It is emptied before each export, but only if it is empty or was created by an earlier export (it holds a `.mockkit-export` marker file).

### `php artisan mockkit:install`

Publishes `config/mockkit.php` (`--force` overwrites it) and adds the output directory and `public/mockkit-manifest.json` to `.gitignore`.

## Configuration

See [`config/mockkit.php`](config/mockkit.php) for every option.

### Logged-in pages

```php
'auth' => [
    'guard' => null,   // the default guard
    'user' => 1,       // log in as the user with ID 1 on every page
],

'pages' => [
    '/login' => ['auth' => ['user' => null]],                          // render as a guest
    '/admin' => ['auth' => ['user' => [App\MockKit\Users::class, 'admin']]],
],
```

The user can be an identifier, `[Class::class, 'method']`, `'Class@method'` or an invokable class name. Closures work too, but they make `php artisan config:cache` fail, so prefer the other forms.

### State variations

A state variation is another version of a page, exported to `{page path}/__state/{name}/`. Define states in the `states` config and list their paths in the sitemap of `mockkit.json` like any other page:

```json
{ "type": "page", "name": "Register (errors)", "path": "/register/__state/validation-error/" }
```

```php
'states' => [
    '/register' => [
        // Put errors and old input into the session, then render /register.
        'validation-error' => [
            'session' => [
                'errors' => ['email' => 'The email must be a valid email address.'],
                'old' => ['name' => 'Taro Yamada', 'email' => 'invalid'],
            ],
        ],
        // Really submit the form (through your validation rules) and render the page it ends on.
        'submitted' => [
            'submit' => [
                'method' => 'POST',
                'uri' => '/register',
                'data' => ['name' => 'Taro Yamada', 'email' => 'taro@example.com'],
            ],
        ],
    ],
    '/users' => [
        'page-2' => ['query' => ['page' => 2]],
    ],
],
```

A state can combine these, applied in this order:

| Key        | What it does                                                                                                                                                                                                                                 |
| ---------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `query`    | Adds query string parameters to the request.                                                                                                                                                                                                 |
| `session`  | Puts `errors` (field => message or messages), `error_bags` (bag => field => messages), `old` (old input) and `flash` (any other session data, e.g. `status`) into the session before rendering.                                             |
| `callback` | `[Class::class, 'method']`, `'Class@method'` or an invokable class, called with the request (`$request`) before it is sent. It can change the request or the application, or return another request.                                    |
| `submit`   | Opens `from` (the page itself by default) to get a session and the CSRF token, sends `method` (`POST`) to `uri` (the page itself) with `data` and `headers`, and follows redirects unless `follow` is `false`. CSRF protection stays on. |

A state can also set `auth` (`guard`, `user`) to render as another user. Database writes made by `submit` are rolled back like any other write.

A state in the sitemap that is not defined in `states` is an error. A state defined in `states` but missing from the sitemap is still exported, with a warning (an error with `--strict`), because MockKit would not list it.

### Previewing with `mockkit dev`

`npx @mockkit/cli dev` runs your development server (`build.devCommand`) and shows the application through the MockKit viewer, which proxies requests to it. In the `local` environment, this package makes `url()`, `route()`, `asset()`, redirects and `back()` use the viewer's address instead of the development server's, so that links stay inside the viewer. The viewer sends its address in the `X-MockKit-Origin` header; the header is ignored in any other environment, and `dev.viewer_origin` turns the feature off.

Because any client that reaches the development server could send the header, it is only trusted when the viewer's address is `localhost`, a subdomain of `localhost` or a loopback address. If you run the viewer on another host (`npx @mockkit/cli dev --host`), add that host to `dev.allowed_hosts` (wildcards such as `*.example.test` are accepted).

### Side effects

Controllers really run while exporting, so:

- Each connection in `database.transaction` (the default connection by default) is wrapped in a transaction that is rolled back at the end. `database.seeders` run inside it, so you can seed demo data for the mockup.
- Mail, notifications and queued jobs are faked by default. Events and outgoing HTTP requests can be faked with `fake.event` and `fake.http`.

Run the export against a local database, never against production.

## Limitations

- Pages are static: forms in the exported pages cannot be submitted, and query strings are ignored. Export the states you want to show as state variations instead.
- Livewire components and Inertia page navigation need a server and do not work in the exported pages.
- Directories in `public/` that are symbolic links, such as `public/storage` from `php artisan storage:link`, are not copied (a warning names them), because they often hold uploaded files. Set `public.follow_symlinks` to `true` to copy them, or add them to `public.exclude` to hide the warning.
- A page path whose last segment contains a dot, such as `/users/john.doe`, is written as a file of that name instead of `users/john.doe/index.html`, so MockKit cannot serve it as a page. Use paths without a dot in the last segment for pages.

## Development

```bash
composer install
composer test
```

The code must stay compatible with PHP 7.3 (no typed properties, arrow functions, `match`, union types, ...). CI runs the tests on every supported Laravel version.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT
