# Silverstripe Code Scanner

[![CI](https://github.com/brad-tipper/silverstripe-code-scanner/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/brad-tipper/silverstripe-code-scanner/actions/workflows/ci.yml)

Adds a **Software** tab to Settings (SiteConfig) that lists every package in `composer.lock` and flags:

- **Vulnerable** versions, using the [Packagist security advisory API](https://packagist.org/apidoc)
- **Out of date** versions, compared with the latest stable release (and the latest in the installed major)
- **Abandoned** packages

It can also provide a token-protected JSON API, run a daily scan and email you about vulnerable packages. All three are off by default. The module only reports. It never changes your dependencies.

## Requirements

- Silverstripe CMS 5 or 6, with `silverstripe/siteconfig`
- Outbound HTTPS to `packagist.org` and `repo.packagist.org`

## Installation

The package is not on Packagist, so first add its repository to your project's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/brad-tipper/silverstripe-code-scanner" }
]
```

```sh
composer require bradtipper/silverstripe-code-scanner:dev-main
```

Then build the database and run the first scan:

| | CMS 5 | CMS 6 |
|---|---|---|
| Build | `vendor/bin/sake dev/build flush=1` | `vendor/bin/sake db:build --flush` |
| Scan | `vendor/bin/sake code-scanner/scan` | `vendor/bin/sake code-scanner:scan` |

A failed scan exits with a non-zero code. A scan makes one metadata request per package, so allow some time (about 20 seconds for 100 packages in testing).

## The Software tab

Administrators can see the tab. To give it to others, grant the permission **View installed software versions and vulnerabilities**. They also need access to Settings.

The package list is read from `composer.lock` each time the tab loads. Vulnerability and version details come from the last scan, and loading the tab makes no external requests.

| Status | Meaning |
|---|---|
| Vulnerable | At least one advisory covers the installed version |
| Out of date | A newer stable release exists, possibly in a newer major version |
| Abandoned | Packagist marks the package as abandoned |
| Unknown | It could not be determined, e.g. a branch such as `dev-main`, or a package Packagist does not list |
| Not checked | Not scanned yet, excluded, or the version changed since the last scan |

If a scan cannot get advisory data, it fails, keeps the previous results and shows the error. A failed lookup is never reported as "no vulnerabilities".

"Earliest newer release with no listed advisory" is a starting point for an upgrade. It may be in a newer major version, and it may not fit your other version constraints. Check with `composer why-not vendor/package <version>`.

## Configuration

Everything is optional. Put it in your project's YAML, for example `app/_config/code-scanner.yml`, then flush.

```yaml
---
Name: app-code-scanner
---
BradTipper\CodeScanner\Services\PackagistClient:
  # Packagist asks API users for a contact address and may block clients without one.
  # It is sent to Packagist in the User-Agent header.
  contact_email: 'you@example.com'

BradTipper\CodeScanner\Services\Scanner:
  # Never sent to Packagist. Wildcards are allowed.
  excluded_packages:
    - 'mycompany/*'

BradTipper\CodeScanner\Services\LockFileReader:
  include_dev: true     # include "packages-dev"
  # lock_path: '/absolute/path/to/composer.lock'
```

## API

```yaml
BradTipper\CodeScanner\Control\ApiController:
  enabled: true
  token: 'replace-with-a-long-random-string'
```

To keep the secret out of version control, leave `token` unset and set the `CODE_SCANNER_API_TOKEN` environment variable (e.g. in `.env`). `enabled: true` is still required.

The token must be **at least 24 characters**, otherwise the API stays off and a warning is logged. One way to generate one: `openssl rand -hex 32`.

```sh
curl -H "Authorization: Bearer $TOKEN" https://example.com/code-scanner/api
curl -H "X-Api-Token: $TOKEN"          https://example.com/code-scanner/api?filter=vulnerable
```

Use `X-Api-Token` if your web server strips the `Authorization` header. Tokens in the query string are not accepted. Only use the API over HTTPS. It has no built-in rate limiting.

| Code | Meaning |
|---|---|
| 200 | Report returned |
| 401 | Missing or wrong token |
| 404 | API disabled, or no usable token |
| 405 | Not a GET or HEAD request |
| 500 | The report could not be built |

The API returns stored results and never triggers a scan.

```json
{
  "phpVersion": "8.3.0",
  "lastScanned": "2026-01-01 03:17:00",
  "lastAttempt": "2026-01-01 03:17:00",
  "lastError": null,
  "summary": { "total": 1, "vulnerable": 1, "outdated": 1, "abandoned": 0, "unknown": 0 },
  "packages": [
    {
      "name": "vendor/package",
      "version": "1.0.0",
      "type": "library",
      "dev": false,
      "checked": true,
      "vulnerable": true,
      "advisories": [
        { "id": "…", "title": "…", "cve": "…", "severity": "high", "link": "https://…", "affectedVersions": "<1.0.1" }
      ],
      "outdated": true,
      "latest": "2.0.0",
      "latestInMajor": "1.4.0",
      "safeVersion": "1.0.1",
      "abandoned": false,
      "note": null
    }
  ]
}
```

`vulnerable` and `outdated` can be `null`, meaning unknown. If you monitor this endpoint, treat `null`, an old `lastScanned` or a non-null `lastError` as needing attention, not as safe. `filter=vulnerable` limits `packages` but not `summary`, and leaves out unknown packages.

## Daily scan

The daily scan rechecks every installed package, so advisories published since your last deployment are picked up. Choose one option.

### Option A: cron

CMS 6:

```cron
17 3 * * * cd /var/www/site && vendor/bin/sake code-scanner:scan
```

CMS 5:

```cron
17 3 * * * cd /var/www/site && vendor/bin/sake code-scanner/scan
```

Run it as the same user as your web server to avoid cache permission problems.

### Option B: queuedjobs

If you already run [`symbiote/silverstripe-queuedjobs`](https://github.com/silverstripe/silverstripe-queuedjobs):

```yaml
BradTipper\CodeScanner\Jobs\DailyScanJob:
  enabled: true
  run_at: '03:17'   # server time
```

Build the database to queue the first run. Each run queues the next one, even if its scan fails. Your normal queue runner must be set up. After changing `run_at`, delete the pending job and build again.

## Email notifications

```yaml
BradTipper\CodeScanner\Services\Notifier:
  recipients:
    - 'ops@example.com'
  from: 'website@example.com'   # optional if Email.admin_email is set
```

After each successful command line or queued scan, recipients get a list of vulnerable packages. This repeats every scan until they are fixed. No email is sent if nothing is vulnerable, if packages are only out of date, or **if the scan fails**, so monitor failures through cron, the job queue or the API. Silverstripe's mailer must be configured. Mail errors are logged.

## Privacy and limitations

- A scan sends installed package names (not versions) to Packagist. Use `excluded_packages` for private names.
- Packages are matched by name. A private package or fork sharing a name with a public one is compared with the public one.
- Only Composer packages in `composer.lock` are checked. npm packages, PHP, the web server and the database are not. The PHP version is shown for reference.
- The lock file records what was resolved, which can differ from what is deployed. For example, dev packages are listed even after `composer install --no-dev`.
- No advisory does not prove a package is safe.

## Development

See [CONTRIBUTING.md](CONTRIBUTING.md) for running the tests, the pull request workflow and releases. Report security problems privately, as described in [SECURITY.md](SECURITY.md).

## Licence

[BSD-3-Clause](LICENSE)

## Background

This is a new implementation of an idea covered by [`bringyourownideas/silverstripe-maintenance`](https://github.com/bringyourownideas/silverstripe-maintenance) and its companion [security checker](https://github.com/bringyourownideas/silverstripe-composer-security-checker). The security checker stopped working in January 2021 when the service it relied on shut down. No code from either module is used.
