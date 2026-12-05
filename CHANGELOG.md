# Changelog

All notable changes to `mockkit/laravel` are documented in this file. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0]

First release.

### Added

- `php artisan mockkit:export` renders the pages in the sitemap of `mockkit.json` through the application's HTTP kernel and writes them as static files, with root-relative URLs and the files of `public/`.
  - Options: `--path`, `--output`, `--dry-run` and `--strict`.
  - Logged-in pages, globally or per page.
  - Side effects are contained: database writes are rolled back, and mail, notifications and queued jobs are faked.
- State variations (`{path}/__state/{name}/`) built from query parameters, session data (errors, old input, flash data), callbacks and real form submits that keep CSRF protection on.
- `php artisan mockkit:install` publishes `config/mockkit.php` and updates `.gitignore`.
- In the `local` environment, links and redirects stay inside the MockKit viewer during `mockkit dev` (the `X-MockKit-Origin` header, trusted for viewers on localhost or in `dev.allowed_hosts`).
- Symbolically linked directories in `public/` (such as `public/storage`) are skipped with a warning unless `public.follow_symlinks` is set.
- Laravel 8 to 13 on PHP 7.3 to 8.4.

[Unreleased]: https://github.com/gengosha/mockkit-laravel/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/gengosha/mockkit-laravel/releases/tag/v0.1.0
