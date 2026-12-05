# Releasing

`mockkit/laravel` is distributed through [Packagist](https://packagist.org/packages/mockkit/laravel). Packagist reads the Git tags of this repository, so a release is a tag on `main`.

## Every release

1. Make sure the `tests` and `integration` workflows pass on `main`.
2. Move the entries under `[Unreleased]` in `CHANGELOG.md` to a new version section, update the links at the bottom, and merge that change into `main`.
3. Tag the merge commit and push the tag:

   ```bash
   git switch main && git pull
   git tag -a v0.2.0 -m "v0.2.0"
   git push origin v0.2.0
   ```

4. Create a GitHub release from the tag with the changelog section as its notes.
5. Check that the version appears on https://packagist.org/packages/mockkit/laravel within a few minutes.

Follow [Semantic Versioning](https://semver.org/). While the version is 0.x, a change that breaks the configuration or the commands bumps the minor version.

## Changes that affect @mockkit/cli or the viewer

The contracts with the [`gengosha/mockkit`](https://github.com/gengosha/mockkit) repository are listed in its `docs/laravel-support.md` (section 4.2): the `mockkit.json` schema, the generate command, the `.mockkit-export` marker and the `X-MockKit-Origin` header. Open a matching issue there when one of them changes.

## First release (one time)

1. Make `main` the default branch of the repository.
2. Tag `v0.1.0` on `main` as above.
3. Sign in to https://packagist.org with the GitHub account of a maintainer, choose **Submit**, and enter `https://github.com/gengosha/mockkit-laravel`. This creates the `mockkit` vendor.
4. Make sure Packagist updates automatically: with a GitHub-linked Packagist account this is set up for you; otherwise follow the instructions on the package page.
5. Add other maintainers on the package page if needed.
