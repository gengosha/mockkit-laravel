# mockkit/laravel

Export a Laravel application as a static mockup and publish it with [MockKit](https://mockkit.app).

`php artisan mockkit:export` renders the pages listed in your `mockkit.json` through the application's own HTTP kernel (no web server needed) and writes them as static files: `/about` becomes `about/index.html`, URLs become root-relative, and the files in `public/` are copied next to them. `npx @mockkit/cli publish` then uploads the result.

> **Status:** under development. State variations (validation errors, completed forms, ...) are planned but not implemented yet.

## Requirements

- PHP 7.3 or later
- Laravel 8 or later
- [`@mockkit/cli`](https://www.npmjs.com/package/@mockkit/cli) to publish

## Getting started

```bash
composer require --dev mockkit/laravel
php artisan mockkit:install      # publishes config/mockkit.php and updates .gitignore
npx @mockkit/cli init            # creates mockkit.json
```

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

### Side effects

Controllers really run while exporting, so:

- Each connection in `database.transaction` (the default connection by default) is wrapped in a transaction that is rolled back at the end. `database.seeders` run inside it, so you can seed demo data for the mockup.
- Mail, notifications and queued jobs are faked by default. Events and outgoing HTTP requests can be faked with `fake.event` and `fake.http`.

Run the export against a local database, never against production.

## Limitations

- Pages are static: forms cannot be submitted, and pages that depend on query strings show the page without them.
- Livewire components and Inertia page navigation need a server and do not work in the exported pages.

## Development

```bash
composer install
composer test
```

The code must stay compatible with PHP 7.3 (no typed properties, arrow functions, `match`, union types, ...). CI runs the tests on every supported Laravel version.

## License

MIT
