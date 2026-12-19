# Laravel Policies

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)
[![PHP ^8.1](https://img.shields.io/badge/PHP-%5E8.1-777BB4.svg)](https://github.com/ahinest-labs/laravel-policies/blob/main/composer.json)

[![GitHub Actions](https://github.com/ahinest-labs/laravel-policies/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravel-policies/actions/workflows/tests.yml)
[![Latest stable version](https://img.shields.io/packagist/v/ahinest/laravel-policies.svg)](https://packagist.org/packages/ahinest/laravel-policies)
[![Total downloads](https://img.shields.io/packagist/dt/ahinest/laravel-policies.svg)](https://packagist.org/packages/ahinest/laravel-policies)
[![MIT license](https://img.shields.io/github/license/ahinest-labs/laravel-policies.svg)](https://github.com/ahinest-labs/laravel-policies/blob/main/LICENSE)

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Use Laravel Policies to publish legal policies in multiple languages and record which PDF version each subject accepted or declined. The decision history remains available when someone withdraws acceptance or a document changes.

## Features

- Manage drafts in private storage, verify integrity with SHA-256 and publish immediately or with a future effective date.
- Find the current version by language and list outstanding acceptance requirements. Archive or withdraw publications while retaining their history.
- Present documents through customizable Blade views with browser viewing and downloads.
- Use the contract, facade and domain events or enable selected groups of the [REST API](API.md).

> **Before deployment** review the public routes. Current documents are publicly readable by default. Set `POLICIES_WEB_ENABLED=false` to disable these routes and rebuild any configuration and route caches.

## Requirements and compatibility

PHP `^8.1` with Fileinfo and Laravel 10–13. Laravel provides `illuminate/contracts`, `database`, `filesystem`, `http` and `support`. Use PDO SQLite with foreign keys enabled or PDO MySQL for MariaDB with InnoDB. The table distinguishes full local SQLite suite runs from the 14 combinations validated in GitHub Actions. See [Testing](#testing) for results.

| Local Laravel version | Minimum PHP | PHP tested locally | PHP verified in CI |
| --- | --- | --- | --- |
| 10.50.5 | 8.1 | 8.2.28, 8.3.37 | 8.1–8.3 |
| 11.57.2 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.4 |
| 12.77.0 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.5 |
| 13.48.0 | 8.3 | 8.3.37 | 8.3–8.6 |

> **Security warning.** [Laravel security support](https://laravel.com/docs/13.x/releases#support-policy) ended on February 4, 2025 for Laravel 10 and March 12, 2026 for Laravel 11. Tests establish functional compatibility. Composer blocks normal resolution of these versions due to known vulnerabilities. Advisory ID exceptions are limited to isolated CI. Keep them out of your application.

## Installation

```bash
composer require ahinest/laravel-policies
```

Laravel discovers `Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider` automatically. If discovery is disabled, register this class in `bootstrap/providers.php` (Laravel 11–13) or the `providers` array in `config/app.php` (Laravel 10).

The provider registers the migrations automatically. Select the application database before running them. Rolling back all package migrations removes the package tables and their data.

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

For S3-compatible storage, install the [Laravel S3 adapter](https://laravel.com/docs/13.x/filesystem#s3-driver-configuration) in the application. Configure a private disk in `config/filesystems.php` with the provider’s bucket, credentials, region and endpoint. Set `POLICIES_DISK` to its name. The disk must support existence checks, private writes, immediate stream reads and deletion. The package does not install the adapter. For a local MinIO endpoint, enable path-style addressing when required. Keep previously used disks configured. Each version retains its original disk. Allow enough private temporary space for one complete copy per concurrent download.

### Public access

| Setting in `config/policies.php` | Environment variable | Default |
| --- | --- | --- |
| `web.enabled` | `POLICIES_WEB_ENABLED` | `true` |
| `web.prefix` | `POLICIES_WEB_PREFIX` | `policies` |
| `web.middleware` | — | `['web']` |
| `web.inline_pdf` | `POLICIES_WEB_INLINE_PDF` | `true` |

The application can replace the entire middleware list, including with an empty array. The `web` group alone does not require authentication. Add the access controls you need or disable all web routes with `web.enabled`. If using caches, run `php artisan config:cache` and then `php artisan route:cache` after configuration changes. Check for prefix and route name conflicts with your application.

| Default route | Stable name |
| --- | --- |
| `GET /policies` | `policies.index` |
| `GET /policies/{code}/{locale}` | `policies.show` |
| `GET /policies/{code}/{locale}/pdf` | `policies.pdf` |
| `GET /policies/{code}/{locale}/download` | `policies.download` |

The index lists one current version per active policy and language. Filter with `/policies?locale=es`. An empty selection produces an empty list. The detail page and PDF routes return 404 if no current version exists for the requested code and language. There is no language fallback. Laravel controls the language of the interface labels.

Codes made of ASCII letters, digits, hyphens and underscores are used directly. For other codes, `PolicyCode::segment()` returns `~` followed by the UTF-8 bytes in lowercase hexadecimal. For example, `a/b` maps to `~612f62`. The original code stays unchanged. Always use this helper when building Blade links or providing a URL to your frontend.

```blade
<a href="{{ route('policies.show', ['code' => \Ahinest\LaravelPolicies\Http\PolicyCode::segment($policy->code), 'locale' => 'en']) }}">
    {{ $policy->name }}
</a>
```

Publish the views with `php artisan vendor:publish --tag=policies-views`. Customize `layout.blade.php`, `index.blade.php`, `show.blade.php` and `metadata.blade.php` under `resources/views/vendor/policies`. Each can be overridden separately. The index receives `$items` and the detail page receives `$item` and `$inline`. Each item contains `title`, `type`, `locale`, `version`, `effectiveAt` and `route`. For example, use `route('policies.download', $item['route'])`. Keep Blade escaping enabled. The views are standalone and use the configured translation namespace.

#### Viewing and downloading

Setting `web.inline_pdf=false` hides the viewer and makes `policies.pdf` return 404. The download remains available as an attachment. The embedded `iframe` depends on the native PDF viewer and browser settings. Basic validation and checksum verification cannot rule out active or malicious content. If you must display untrusted documents, use an isolated origin without application credentials and assess files before publication.

The server opens the private PDF once, verifies size and SHA-256 on a temporary copy and streams that copy. Allow protected temporary storage for each concurrent transfer. Remote storage must deliver the entire object before the first byte can be sent. The package generates no storage links and does not implement partial downloads. Missing, altered or unreadable documents return 404 without storage details.

The server checks the current version after preparing the copy and again when delivery starts. After headers have been sent, it can only interrupt the body. Previously transmitted bytes and saved copies cannot be recalled. Honor `Cache-Control: private, no-store` on proxies and CDNs. The internal `readDocument()` operation does not replace these checks.

## Optional REST API

The [API guide](API.md) covers the 26 routes, parameters, Gates, SPA examples and warnings after commit. The API is disabled by default. Set `POLICIES_API_ENABLED=true` to enable the current catalog at `/api/policies`. Set `POLICIES_API_PUBLIC_ENABLED=false` to exclude it. The web routes have a separate switch.

Enable `POLICIES_API_ACCEPTANCES_ENABLED` and `POLICIES_API_ADMIN_ENABLED` independently. Configure your application's middleware and guard. Both groups require an authenticated, persisted subject. Administration also requires an explicit Gate for each operation. Rebuild configuration and route caches after changes.

Personal routes return 404 for drafts and future publications without personal history. Accepting or declining a previously effective version that is no longer current still returns 409. Laravel receives summaries of internal failures caught by the package. Review context added by your application handler and restrict log access.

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
use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Facades\Policies;

$api = app(PoliciesContract::class);
$policy = $api->createPolicy([
    'code' => 'site-terms',
    'name' => 'Site terms',
    'requires_acceptance' => true,
]);

Policies::find('site-terms')->is($policy); // true
$policy->versions()->count(); // 0
```

- `Policy` reserves its unique code even after soft deletion.
- `PolicyVersion` is unique per policy, version and locale. Its status defaults to `PolicyVersionStatus::Draft`. It stores document metadata only.
- `PolicyAcceptance` stores repeated actions using `PolicyAcceptanceAction`. Its `acceptable()` relation supports numeric IDs, UUIDs and ULIDs. The subject model defines its own key type. JSON metadata is returned as an array.

Foreign keys prevent physical deletion of policies with versions and versions with decisions.

### Contract and facade

The provider registers `PoliciesManager` as the shared implementation of `PoliciesContract`. Inject the contract into classes resolved by Laravel or import the `Ahinest\LaravelPolicies\Facades\Policies` facade. Both delegate to the same actions. The application authorizes every operation, including administrative queries and document reads.

`createPolicy()` requires `code` (1–100 characters) and `name` (1–255), with surrounding whitespace trimmed. It accepts `description` (UTF-8 text up to 65535 bytes or `null`) and strict booleans `is_active`, `requires_acceptance` and `requires_reacceptance`. Their defaults are `true`, `false` and `false`. `updatePolicy()` accepts partial changes except `code`. Unknown fields, invalid types and reserved codes raise `InvalidArgumentException`. The unique index also protects against concurrent inserts, which can raise a database error.

`find()` and `all()` include inactive policies. Use `withTrashed: true` to include deleted policies. Deactivating or soft deleting a policy removes it from current versions and pending requirements. Versions, PDFs and decisions remain intact. Restoration preserves the previous activation flag. Once available, the policy is evaluated using current dates, settings and history. The interface provides no physical deletion of policies.

### Public signatures

All 27 methods are available on the contract and facade. `Model` is a persisted Eloquent subject. The contract declares `mixed` for `readDocument()`. Its PHPDoc and the facade specify that the return value is a stream resource (`resource`) that you must close. Check permissions before opening the stream or exposing the content.

```text
createPolicy(array $attributes): Policy
updatePolicy(Policy $policy, array $attributes): Policy
deletePolicy(Policy $policy): void
restorePolicy(Policy $policy): Policy
find(string $code, bool $withTrashed = false): ?Policy
all(bool $withTrashed = false): Collection<int, Policy>

createDraft(int $policyId, string $title, string $version, string $locale, UploadedFile $file): PolicyVersion
replaceDraft(PolicyVersion $version, UploadedFile $file): PolicyVersion
deleteDraft(PolicyVersion $version): void
publish(PolicyVersion $version, ?DateTimeInterface $effectiveAt = null): PolicyVersion
archive(PolicyVersion $version): PolicyVersion
withdrawVersion(PolicyVersion $version): PolicyVersion
verifyDocument(int $versionId): bool
readDocument(int $versionId): mixed

current(string $code, string $locale, ?DateTimeInterface $at = null): ?PolicyVersion
currentAll(?DateTimeInterface $at = null): Collection<int, PolicyVersion>
scheduled(?string $code = null, ?string $locale = null): Collection<int, PolicyVersion>
versions(string $code, ?string $locale = null): Collection<int, PolicyVersion>

accept(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
decline(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
withdrawAcceptance(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
latestDecision(Model $subject, PolicyVersion $version): ?PolicyAcceptance
hasAccepted(Model $subject, PolicyVersion $version): bool
hasAcceptedCurrent(Model $subject, string $code, string $locale): bool
satisfiesRequirement(Model $subject, string $code, string $locale): bool
pending(Model $subject, string $locale): Collection<int, PolicyVersion>
acceptanceHistory(Model $subject, ?Policy $policy = null, ?PolicyVersion $version = null, ?PolicyAcceptanceAction $action = null): Collection<int, PolicyAcceptance>
```

### Draft documents

Use the active policy above and an authorized `Illuminate\Http\UploadedFile` in `$upload`. Call the actions outside any existing database transaction. The example reads the first five bytes after checking integrity.

```php
$draft = $api->createDraft($policy->id, 'Site terms', '1.0', 'en', $upload);

if ($api->verifyDocument($draft->id)) {
    $stream = $api->readDocument($draft->id);
    try {
        $header = fread($stream, 5); // %PDF-
    } finally {
        fclose($stream);
    }
}
```

Each upload checks readability, real size (1 KB = 1024 bytes), content MIME, PDF header, cross-reference offset and end marker. This basic check cannot detect all malformed or malicious PDFs. The application is responsible for any additional scanning. The generated path uses a UUID and a normalized locale such as `es-mx` for `ES_MX`.

`verifyDocument($versionId)` checks size and SHA-256 on the original disk. It returns `false` for missing or altered files. `readDocument($versionId)` opens a separate stream without verifying it. Close it after use. Use the PDF routes to deliver verified bytes.

`replaceDraft($draft, $upload)` returns the updated version. Use that instance for subsequent changes. `deleteDraft($draft)` removes the row and attempts to remove the file. Both operations require a current draft with no publication date or decision history.

Storage and database changes are not atomic. The package attempts to discard a new file if persistence fails, and removes the old one only after commit. If `DocumentCleanupException` occurs, inspect the saved version and reconcile unreferenced files before retrying.

### Publishing and effective dates

After authorizing the operation, use the draft created above. The policy must be active and not soft deleted. Publication checks the file and SHA-256 under a database lock. Run these actions outside an existing transaction.

```php
$published = Policies::publish($draft);
$current = $api->current('site-terms', 'en');
$history = $api->versions('site-terms', 'en');
```

The example publishes immediately. For a different draft, pass a future `DateTimeInterface` as the second argument to `publish()`. The version becomes `published` immediately and takes effect at `effective_at`. Earlier dates and duplicate effective seconds for the same policy and locale are rejected. No scheduler is required.

| Contract query | Result |
| --- | --- |
| `current($code, $locale, $at = null)` | Effective version or `null` at the given instant, defaulting to now. |
| `currentAll($at = null)` | At most one effective version per policy and locale. |
| `scheduled($code = null, $locale = null)` | Upcoming published versions, earliest first. |
| `versions($code, $locale = null)` | All publications, newest first, including terminal states and inactive or deleted policies. Restrict this administrative query. |

`archive($version)` requires a published version that is not currently effective. `withdrawVersion($version)` can also end an effective version. Both preserve the PDF, original dates and existing decisions. `archived` and `withdrawn` are final. No automatic archiving occurs.

The most recent effective date wins, regardless of version labels. A cancellation before entry preserves the previous version. Ending a version at or after entry leaves a gap until the next effective date. Reference queries use the current policy visibility and return the stored status. They cannot reconstruct past policy activation or missing historical end dates.

Use the actions for all transitions. Eloquent instance checks block edits and deletion after publication. Query Builder, bulk writes, silent operations that skip events and direct SQL can bypass protections. Restrict direct database and disk access. On a conflict, reload the version before deciding whether to retry.

### Decisions and acceptance requirements

Decision queries and writes match both the morph type and the subject ID byte for byte. Differences in case or accents identify separate subjects even when the history table uses a case-insensitive or accent-insensitive collation. The application must be able to distinguish the keys in its own subject table. No migration or key conversion is required.

The application must authorize each operation, identify the subject using a persisted Eloquent model (`$subject`) and retain the exact version shown to them (`$published` from the previous example). Use trusted data. Keep numeric IDs, UUIDs or ULIDs and Eloquent morph map aliases stable. Run the actions outside an existing transaction.

```php
use Ahinest\LaravelPolicies\DTOs\DecisionContext;

$context = new DecisionContext(metadata: ['source' => 'portal']);
$decision = $api->accept($subject, $published, $context);

$accepted = $api->hasAcceptedCurrent($subject, 'site-terms', 'en');
$pending = $api->pending($subject, 'en');
```

If the version is still current, `$accepted` is `true` and `$pending` excludes that version. Acceptance can be voluntary. Recording acceptance or withdrawal does not automatically determine its legal effects.

`accept()`, `decline()` and `withdrawAcceptance()` return a `PolicyAcceptance` entry and take `($subject, $version, $context = null)`. `accept()` and `decline()` check the effective version after locking the policy and version on the write connection. If it changed, they throw `LogicException`. Present the current document before requesting another decision. `withdrawAcceptance()` withdraws an existing acceptance of the specified version, including a historical version.

Repeating the last action for the same subject and version returns the original row with its original context. Acceptance and refusal retries still require a current version. A different action appends an entry using server time in UTC. InnoDB serializes changes per policy. After a lock error, check the state again before retrying.

| Contract query | Result |
| --- | --- |
| `latestDecision($subject, $version)` | Latest decision on that version or `null`. |
| `hasAccepted($subject, $version)` | The last action on that version is `accepted`. |
| `hasAcceptedCurrent($subject, $code, $locale)` | Explicit acceptance of the current version. |
| `satisfiesRequirement($subject, $code, $locale)` | No outstanding requirement for that code and language. |
| `pending($subject, $locale)` | Current mandatory versions awaiting acceptance with their policies eager loaded. |
| `acceptanceHistory($subject, $policy = null, $version = null, $action = null)` | History by descending `recorded_at` and `id`. Combines `Policy`, `PolicyVersion` and `PolicyAcceptanceAction` filters. |

Without a current version, including when a policy is inactive or deleted, `hasAcceptedCurrent()` returns false and `satisfiesRequirement()` returns true. Policies with `requires_acceptance` set to false also produce no pending items. Mandatory policies use their current settings.

- When `requires_reacceptance` is true, the current version needs explicit acceptance.
- When `requires_reacceptance` is false, the latest explicit decision on the current version takes priority. If absent, the last decision on earlier versions of the same policy and language applies. A later refusal or withdrawal prevents an older acceptance from resurfacing. Future versions are excluded and no implicit entries are added to the history.

`DecisionContext` optionally takes `ipAddress` (valid IPv4 or IPv6), `userAgent` (UTF-8 up to 1024 bytes) and `metadata` (array encoding to at most 8192 JSON bytes). `policies.record_ip` (`POLICIES_RECORD_IP`) and `policies.record_user_agent` (`POLICIES_RECORD_USER_AGENT`) default to `false`. Set each option to `true` only if you need to retain that value. The domain action receives the context explicitly. The REST API builds it from the request according to these settings. Metadata is stored independently of both settings. Select only necessary fields and restrict access to the history.

Persisted `PolicyAcceptance` instances reject edits and deletion. Direct inserts bypass recording rules. Direct SQL, bulk operations and other paths that skip model protections can alter the history.

## Laravel events

Register listeners by class through `Illuminate\Support\Facades\Event::listen()`. Events live in `Ahinest\LaravelPolicies\Events` and carry read-only values. Dates are UTC ISO 8601 strings. `effectiveAt` is `null` for drafts. Decision events omit the subject’s identity and context.

| Events | Properties |
| --- | --- |
| `PolicyCreated`, `PolicyUpdated`, `PolicyDeleted`, `PolicyRestored` | `policyId`, `code` |
| `PolicyVersionCreated`, `PolicyVersionUpdated`, `PolicyVersionDeleted`, `PolicyVersionPublished`, `PolicyVersionArchived`, `PolicyVersionWithdrawn` | `policyId`, `versionId`, `locale`, `version`, `effectiveAt` |
| `PolicyAccepted`, `PolicyDeclined`, `PolicyAcceptanceWithdrawn` | `policyId`, `versionId`, `acceptanceId`, `recordedAt` |

Actions own their transactions. Call them outside external transactions. They dispatch once after committing a change, including when invoked directly. A rollback, rejected operation or retry without changes produces no success event. `PolicyDeclined` represents a recorded refusal. Scheduled publication is reported at publication time. No automatic event fires on the effective date. Direct Eloquent and SQL writes bypass these package events.

Dispatch is synchronous with no durable delivery guarantee. A crash between commit and dispatch can lose the notification. If a listener fails, `Ahinest\LaravelPolicies\Exceptions\EventDispatchException` retains `event` and the cause in `getPrevious()`. The change is committed and other listeners may have acted. Reconcile effects before retrying.

`DocumentCleanupException::$committed` is `true` when cleanup of the previous PDF fails after committed replacement or deletion. The action still attempts event delivery. If delivery also fails, `EventDispatchException::$cleanupFailure` holds the cleanup exception. A `false` value for `committed` indicates a failed compensation without a known successful commit. There is no success event. Check the database and disk before removing files.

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

All seven local combinations in the table passed the 95 integration tests on SQLite (3.39.2 with PHP 8.2.28 and 3.54.1 with PHP 8.3.37). [GitHub Actions](https://github.com/ahinest-labs/laravel-policies/actions/workflows/tests.yml) passed all 14 matrix combinations, MariaDB 10.11 integration and concurrency tests, and the style check.

For MariaDB, use a disposable local 10.11 instance with an empty `laravel_policies_test` database and a `policies_test` user restricted to that database. Set `POLICIES_TEST_MARIADB_PORT` and `POLICIES_TEST_MARIADB_PASSWORD` for the test process. Connections use UTC. Run the integration suite and both locking tests with these variables set.

```bash
php vendor/bin/phpunit --fail-on-skipped --fail-on-empty-test-suite tests/Integration
php vendor/bin/phpunit --fail-on-skipped --fail-on-empty-test-suite tests/MariaDB/PublicationLockTest.php
php vendor/bin/phpunit --fail-on-skipped --fail-on-empty-test-suite tests/MariaDB/AcceptanceLockTest.php
```

With PHP 8.3.37 and Laravel 13.48.0, all 95 integration tests and both concurrency tests passed on MariaDB 10.11.19. The concurrency tests use independent sessions to verify that publication prevents competing draft changes and that retrying a decision is idempotent.

Isolated Laravel 10–13 applications on PHP 8.3.37 installed the local distribution without the package's development dependencies. Checks covered provider discovery, migrations and rollback, configuration and view publishing, the contract and facade, configuration and route caches, web and API routes, PDF delivery and acceptance. Laravel 10 and 11 used dependencies locked for compatibility testing.

A separate check using Laravel's S3 adapter with MinIO verified private access, draft replacement and cleanup, publication, HTTP delivery and detection of damaged or unavailable objects. AWS S3 was not tested directly.

## Security and application responsibilities

- Authenticate subjects and authorize each operation. Web views are public by default. The REST API requires explicit activation.
- Protect the database, disk and temporary copies. Direct SQL and bulk operations can bypass Eloquent safeguards. PDF validation and SHA-256 checks cannot replace scanning for malicious content.
- Provide acceptance and withdrawal interfaces, banners and cookie controls. Decide what data to retain, for how long and who can access it. Your application is responsible for regulatory compliance. The package does not guarantee it.

## Changelog

[Release history](CHANGELOG.md)

## License

[MIT](LICENSE)
