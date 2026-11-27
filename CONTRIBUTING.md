# Contributing

## Workflow

`main` is protected. All changes, including the maintainer's, go through a pull request.

1. Branch from `main`, e.g. `fix/advisory-matching` or `feature/scan-button`.
2. Make the change, with tests.
3. Add an entry under "Unreleased" in `CHANGELOG.md`.
4. Open a pull request. The **CI passed** check must succeed, the branch must be up to date
   with `main`, and review conversations must be resolved.
5. Pull requests are squash merged, so write the title as the commit message.

## What CI checks

| Job | Checks |
|---|---|
| Lint | `composer validate`, PHP syntax, PSR-12 (`phpcs`) |
| Test matrix | PHPUnit and a smoke test on CMS 5 and 6, several PHP versions, MySQL and SQLite |
| Without queuedjobs | The module still works without the optional dependency |

CI also runs weekly to catch breakage from new upstream releases. GitHub pauses scheduled
workflows in public repositories after 60 days without activity. Re-enable it from the Actions tab.

## Running the tests locally

You need PHP, Composer and the `intl`, `gd`, `tidy`, `zip` and `sqlite3` extensions
(or a Docker image that has them). From the repository root, using a directory outside it:

```sh
.github/scripts/create-test-project.sh 6 /tmp/ss6 .
(cd /tmp/ss6 && vendor/bin/phpunit --bootstrap vendor/silverstripe/framework/tests/bootstrap.php \
    vendor/bradtipper/silverstripe-code-scanner/tests/php)
.github/scripts/smoke-test.sh 6 /tmp/ss6
```

Use `5` for CMS 5. SQLite is the default; the first script's header lists the MySQL settings.
Tests must not make real requests to Packagist. Run `phpcs` to check the coding standard.

## CMS 5 and 6 compatibility

One codebase supports both, so:

- Avoid classes that moved or changed signature between versions, such as `BuildTask`.
- A class extending an optional or version-specific class needs a `class_exists` guard,
  because Silverstripe autoloads every class while building config.

## Releasing (maintainer)

1. In a pull request, rename "Unreleased" in `CHANGELOG.md` to the version and date.
2. After merging, tag that commit on `main` without a `v` prefix, and push the tag:

   ```sh
   git switch main && git pull
   git tag -a 1.0.0 -m "1.0.0"
   git push origin 1.0.0
   ```

The Release workflow reruns CI and, if it passes, creates the GitHub release.
Release tags cannot be moved or deleted, so fix a bad release with a new version.
