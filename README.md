# Laravel Policies

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

## User guide

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Policies provides Eloquent models and migrations for legal policies, document versions and a history of decisions by subject. It includes provider discovery, publishable configuration and translations. Version 1.0.0 has not been released.

The package stores private PDFs, manages drafts and supports immediate and scheduled publication, archiving, withdrawal and historical queries. It records acceptance, refusal and withdrawal and lists outstanding requirements by language. HTTP endpoints are pending. The application remains responsible for consent screens, cookies and access control.

## Requirements and compatibility

PHP `^8.1` with Fileinfo and Laravel 10–13. Laravel provides `illuminate/contracts`, `database`, `filesystem`, `http` and `support`. Use SQLite with foreign keys enabled or MariaDB with InnoDB. The table covers infrastructure tests and the configured CI matrix. See [Testing](#testing) for feature checks.

| Laravel | Minimum PHP | PHP tested locally | PHP configured in CI |
| --- | --- | --- | --- |
| 10.50.5 | 8.1 | 8.2.28, 8.3.37 | 8.1–8.3 |
| 11.57.2 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.4 |
| 12.77.0 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.5 |
| 13.48.0 | 8.3 | 8.3.37 | 8.3–8.6 |

> **Security warning.** Laravel 10 and 11 are outside security support. Composer blocks normal dependency resolution for these versions. Their isolated tests use exceptions for known advisories. Keep these exceptions out of consumer applications. GitHub Actions runs are pending.

## Local installation

In a Laravel 13 application with PHP 8.3, add this entry to the root `repositories` array in `composer.json`. Adjust the relative path. The alias identifies the local copy.

```json
{
    "type": "path",
    "url": "../laravel-policies",
    "options": {
        "symlink": false,
        "versions": { "ahinest/laravel-policies": "dev-main" }
    }
}
```

```bash
composer require ahinest/laravel-policies:dev-main
```

Laravel discovers `Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider` automatically. If discovery is disabled, register this class in `bootstrap/providers.php` (Laravel 11–13) or the `providers` array in `config/app.php` (Laravel 10).

The provider registers migrations automatically. Run the following command on the intended database, including on upgrade. The new migration adds nullable `ended_at` to `policy_versions` for archive and withdrawal times. Rolling it back loses those dates. Rolling back all migrations removes the tables and their data.

```bash
php artisan migrate
```

## Configuration

To customize the translation namespace, publish the configuration file.

```bash
php artisan vendor:publish --tag=policies-config
```

This creates `config/policies.php` and preserves an existing file. Set `translation_namespace` to a unique, non-empty string. The default is `policies`. If you change it, replace the prefix before `::` in translation keys.

### Private PDF storage

| Key | Environment variable | Default |
| --- | --- | --- |
| `policies.disk` | `POLICIES_DISK` | `local` |
| `policies.directory` | `POLICIES_DIRECTORY` | `policies` |
| `policies.max_size_kb` | `POLICIES_MAX_SIZE_KB` | `10240` (10 MiB) |

Use an exclusive directory outside the web root. Each path segment may contain ASCII letters, digits, hyphens and underscores. The application must authorize access and protect the disk, including Windows ACLs. Keep old disks configured when switching destinations.

For S3-compatible storage, install the [Laravel S3 adapter](https://laravel.com/docs/13.x/filesystem#s3-driver-configuration) in the application. Configure a private disk in `config/filesystems.php` with the provider’s bucket, credentials, region and endpoint. Set `POLICIES_DISK` to its name. The disk must support existence checks, private writes, immediate stream reads and deletion. The package does not install the adapter.

## Usage

With the default configuration, run these calls after Laravel boots.

```php
config('policies.translation_namespace'); // 'policies'
__('policies::messages.title', [], 'en'); // 'Legal policies'
__('policies::messages.title', [], 'es'); // 'Políticas legales'
```

### Persistence

Use a UTC session for MariaDB (`+00:00`). Publication, effective and end dates are normalized to UTC with second precision. Laravel can use another time zone. After migration, create a policy using a code of your choice.

```php
use Ahinest\LaravelPolicies\Models\Policy;

$policy = Policy::create(['code' => 'site-terms', 'name' => 'Site terms']);
$policy->versions()->count(); // 0
```

- `Policy` reserves its unique code even after soft deletion.
- `PolicyVersion` is unique per policy, version and locale. Its status defaults to `PolicyVersionStatus::Draft`. It stores document metadata only.
- `PolicyAcceptance` stores repeated actions using `PolicyAcceptanceAction`. Its `acceptable()` relation supports numeric IDs, UUIDs and ULIDs. The subject model defines its own key type. JSON metadata is returned as an array.

Foreign keys prevent physical deletion of policies with versions and versions with decisions.

### Draft documents

Use the active policy above and an authorized `Illuminate\Http\UploadedFile` in `$upload`. Call the actions outside any existing database transaction. The example reads the first five bytes after checking integrity.

```php
use Ahinest\LaravelPolicies\Actions\CreateDraft;
use Ahinest\LaravelPolicies\Services\PdfStorage;

$draft = app(CreateDraft::class)->execute($policy->id, 'Site terms', '1.0', 'en', $upload);
$documents = app(PdfStorage::class);

if ($documents->verify($draft->id)) {
    $stream = $documents->readStream($draft->id);
    try {
        $header = fread($stream, 5); // %PDF-
    } finally {
        fclose($stream);
    }
}
```

Each upload checks readability, real size (1 KB = 1024 bytes), content MIME, PDF header, cross-reference offset and end marker. This basic check cannot detect all malformed or malicious PDFs. The application is responsible for any additional scanning. The generated path uses a UUID and a normalized locale such as `es-mx` for `ES_MX`.

On `PdfStorage`, `exists($id)` checks the original disk. `verify($id)` compares byte count and SHA-256 by stream and returns false for missing or altered files. `readStream($id)` opens a separate stream without verifying it. Close it after use. Storage errors can raise exceptions.

Resolve `Ahinest\LaravelPolicies\Actions\ModifyDraft` from the container. `replace($draft, $upload)` returns the updated version. Use that instance for subsequent changes. `delete($draft)` removes the row and attempts to remove the file. Both operations require a current draft with no publication date or acceptance history. Direct model writes bypass these checks.

Storage and database changes are not atomic. The package attempts to discard a new file if persistence fails, and removes the old one only after commit. If `DocumentCleanupException` occurs, inspect the saved version and reconcile unreferenced files before retrying.

### Publishing and effective dates

After authorizing the operation, use the draft created above. The policy must be active and not soft deleted. Publication checks the file and SHA-256 under a database lock. Run these actions outside an existing transaction.

```php
use Ahinest\LaravelPolicies\Actions\PublishVersion;
use Ahinest\LaravelPolicies\Services\VersionQueries;

$publish = app(PublishVersion::class);
$versions = app(VersionQueries::class);
$published = $publish->execute($draft);
$current = $versions->current('site-terms', 'en');
$history = $versions->history('site-terms', 'en');
```

The example publishes immediately. For a different draft, pass a future `DateTimeInterface` as the second argument to `execute()`. The version becomes `published` immediately and takes effect at `effective_at`. Earlier dates and duplicate effective seconds for the same policy and locale are rejected. No scheduler is required.

| `VersionQueries` | Result |
| --- | --- |
| `current($code, $locale, $at = null)` | Effective version or `null` at the given instant, defaulting to now. |
| `currentAll($at = null)` | At most one effective version per policy and locale. |
| `scheduled($code = null, $locale = null)` | Upcoming published versions, earliest first. |
| `history($code, $locale = null)` | All publications, newest first, including terminal states and inactive or deleted policies. Restrict this administrative query. |

Resolve `Ahinest\LaravelPolicies\Actions\EndPublication` from the container. `archive($version)` requires a published version that is not currently effective. `withdraw($version)` can also end an effective version. Both preserve the PDF, original dates and existing decisions. `archived` and `withdrawn` are final. No automatic archiving occurs.

The most recent effective date wins, regardless of version labels. A cancellation before entry preserves the previous version. Ending a version at or after entry leaves a gap until the next effective date. Reference queries use the current policy visibility and return the stored status. They cannot reconstruct past policy activation or missing historical end dates.

Use the actions for all transitions. Eloquent instance checks block edits and deletion after publication. Query Builder, bulk writes, silent operations that skip events and direct SQL can bypass protections. Restrict direct database and disk access. On a conflict, reload the version before deciding whether to retry.

### Decisions and acceptance requirements

`AcceptanceQueries` and `RecordDecision` match both the morph type and the subject ID byte for byte. Differences in case or accents identify separate subjects even when the history table uses a case-insensitive or accent-insensitive collation. The application must be able to distinguish the keys in its own subject table. No migration or key conversion is required.

The application must authorize each operation, identify the subject using a persisted Eloquent model (`$subject`) and retain the exact version shown to them (`$published` from the previous example). Use trusted data. Keep numeric IDs, UUIDs or ULIDs and Eloquent morph map aliases stable. Run the actions outside an existing transaction.

```php
use Ahinest\LaravelPolicies\Actions\RecordDecision;
use Ahinest\LaravelPolicies\DTOs\DecisionContext;
use Ahinest\LaravelPolicies\Services\AcceptanceQueries;

$record = app(RecordDecision::class);
$queries = app(AcceptanceQueries::class);
$context = new DecisionContext(metadata: ['source' => 'portal']);
$decision = $record->accept($subject, $published, $context);

$accepted = $queries->hasAcceptedCurrent($subject, 'site-terms', 'en');
$pending = $queries->pending($subject, 'en');
```

If the version is still current, `$accepted` is `true` and `$pending` excludes that version. Acceptance can be voluntary. Recording acceptance or withdrawal does not automatically determine its legal effects.

`RecordDecision` returns a `PolicyAcceptance` entry. All three methods take `($subject, $version, $context = null)`. `accept()` and `decline()` check the effective version after locking the policy and version on the write connection. If it changed, they throw `LogicException`. Present the current document before requesting another decision. `withdraw()` withdraws an existing acceptance of the specified version, including a historical version.

Repeating the last action for the same subject and version returns the original row with its original context. Acceptance and refusal retries still require a current version. A different action appends an entry using server time in UTC. InnoDB serializes changes per policy. After a lock error, check the state again before retrying.

| `AcceptanceQueries` method | Result |
| --- | --- |
| `latest($subject, $version)` | Latest decision on that version or `null`. |
| `hasAccepted($subject, $version)` | The last action on that version is `accepted`. |
| `hasAcceptedCurrent($subject, $code, $locale)` | Explicit acceptance of the current version. |
| `satisfiesRequirement($subject, $code, $locale)` | No outstanding requirement for that code and language. |
| `pending($subject, $locale)` | Current mandatory versions awaiting acceptance with their policies eager loaded. |
| `history($subject, $policy = null, $version = null, $action = null)` | History by descending `recorded_at` and `id`. Combines `Policy`, `PolicyVersion` and `PolicyAcceptanceAction` filters. |

Without a current version, including when a policy is inactive or deleted, `hasAcceptedCurrent()` returns false and `satisfiesRequirement()` returns true. Policies with `requires_acceptance` set to false also produce no pending items. Mandatory policies use their current settings.

- When `requires_reacceptance` is true, the current version needs explicit acceptance.
- When `requires_reacceptance` is false, the latest explicit decision on the current version takes priority. If absent, the last decision on earlier versions of the same policy and language applies. A later refusal or withdrawal prevents an older acceptance from resurfacing. Future versions are excluded and no implicit entries are added to the history.

`DecisionContext` optionally takes `ipAddress` (valid IPv4 or IPv6), `userAgent` (UTF-8 up to 1024 bytes) and `metadata` (array encoding to at most 8192 JSON bytes). `policies.record_ip` (`POLICIES_RECORD_IP`) and `policies.record_user_agent` (`POLICIES_RECORD_USER_AGENT`) default to `false`. Set each option to `true` only if you need to retain that value. No HTTP request is read. Metadata is stored independently of both settings. Select only necessary fields and restrict access to the history.

Persisted `PolicyAcceptance` instances reject edits and deletion. Direct inserts bypass recording rules. Direct SQL, bulk operations and other paths that skip model protections can alter the history.

## Testing

From the package root, use PHP 8.3 and Composer 2.11. Pint has its own dependencies.

```bash
composer validate --strict
composer install
composer check-platform-reqs
composer test
composer -d tools/pint install
composer lint
```

Persistence tests use in-memory SQLite by default. For MariaDB, use a disposable local instance with an empty `laravel_policies_test` database and a `policies_test` user restricted to that database. Set `POLICIES_TEST_MARIADB_PORT` and `POLICIES_TEST_MARIADB_PASSWORD` for the test process. Each test runs and rolls back migrations.

On PHP 8.3.37, persistence and document tests passed on SQLite 3.54.1 (Laravel 10.50.5 and 13.48.0) and MariaDB 10.11.19 (Laravel 13.48.0). Document tests use simulated disks. A separate Laravel 13 application exercised the local disk. No live S3 service was tested.

Publication tests passed on SQLite with Laravel 10.50.5 and 13.48.0, and on MariaDB with Laravel 13.48.0. The regular suite simulates stale instances. With the isolated MariaDB environment above, run `php vendor/bin/phpunit tests/MariaDB/PublicationLockTest.php` separately to check contention across two independent sessions.

Acceptance tests cover SQLite with Laravel 10 and 13 and MariaDB with Laravel 13. Run `php vendor/bin/phpunit tests/MariaDB/AcceptanceLockTest.php` separately in the isolated MariaDB environment to check that a competing decision waits for the lock and a retry after commit returns the original entry.

## Changelog

[Release history](CHANGELOG.md)

## License

[MIT](LICENSE)
