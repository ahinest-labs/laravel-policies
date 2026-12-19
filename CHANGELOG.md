# Laravel Policies — Changelog

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## Unreleased

### Added

- [Optional REST API](API.md) with 26 routes for current publications and PDFs, personal decisions and paginated history, and Gate-protected administration. The API and both private groups require explicit activation.
- English and Spanish JSON responses and confirmed-write warnings for event delivery or document cleanup failures. Do not retry a confirmed operation.

- Public read-only routes for current policies and verified PDF streams. **Routes and inline viewing are enabled by default.** Review access before deploying or set `POLICIES_WEB_ENABLED=false`. Rebuild configuration and route caches after changes.
- English and Spanish Blade pages, language filtering, reversible URL segments for policy codes and customizable views through `policies-views`.
- PDF delivery checks a private temporary copy and rechecks the effective version. Allow temporary disk space for concurrent requests. Set `POLICIES_WEB_INLINE_PDF=false` to keep downloads without the embedded viewer.
- `PoliciesContract`, `PoliciesManager` and the `Policies` facade provide a shared interface for the catalog, documents, publications and acceptance history.
- Validated policy creation, updates, soft deletion, restoration and administrative queries. Existing versions, PDFs and decisions survive soft deletion.
- Thirteen Laravel events report committed changes. `EventDispatchException` distinguishes a delivery failure from a failed write and preserves any simultaneous document cleanup failure.
- `RecordDecision` records acceptance, refusal and withdrawal for a specific subject and version. Consecutive retries return the same entry. IP and User Agent storage are off by default.
- `AcceptanceQueries` distinguishes explicit acceptance from fulfillment of a policy requirement and lists pending versions by language and filtered history.
- Immediate and scheduled effective dates, explicit archiving and withdrawal, and current and historical version queries.
- PDF integrity checks at publication, serialized changes per policy and protection against edits or deletion of published Eloquent instances.
- A migration adds `policy_versions.ended_at` to distinguish early cancellations from later withdrawals. Run `php artisan migrate` before using these actions. Missing historical dates cannot be inferred.
- Private PDF storage on configurable Laravel disks, basic content validation with PHP Fileinfo, streamed reads and SHA-256 verification.
- Creation, replacement and deletion of draft documents with stale version checks and file cleanup on failure. Storage and database operations can require reconciliation.
- Eloquent models for policies, localized versions and decisions by polymorphic subjects, with string-backed enums and JSON metadata.
- Automatically registered migrations for SQLite and MariaDB. Run `php artisan migrate` to create the tables. Foreign keys prevent cascading deletes and the history allows repeated decisions.
- Laravel provider discovery and optional configuration publishing with `policies-config`.
- English and Spanish translations under a configurable namespace.
- A 14-combination PHP and Laravel 10–13 matrix with SQLite. CI includes a separate job for integration and real concurrency on MariaDB 10.11. Laravel 10 and 11 are outside security support and require specific exceptions in isolated CI.

### Changed

- The default catalog filters by language in SQL. Document delivery by ID uses fewer queries, and requirement and pending checks on MariaDB evaluate fewer historical decisions. No migration is required.
- PDF delivery sends the verified copy in blocks of up to 64 KiB to limit peak memory during output processing.
- Policy codes are immutable after creation on Eloquent instance writes. `DocumentCleanupException::$committed` identifies cleanup after a confirmed change.
- Persisted `PolicyAcceptance` instances reject edits and deletion. `recorded_at` is read and written in UTC. No schema change is needed for decisions.
- Use `PublishVersion` and `EndPublication` for transitions. Ordinary instance writes are restricted to drafts. Business dates use UTC at second precision.

### Fixed

- Personal decision requests now return 404 for drafts and future publications without personal history. A previously effective publication that is no longer current still produces a 409 conflict.
- JSON error conversion preserves relevant authentication and rate limit headers.
- Internal API and PDF failures and warnings after commit are reported to Laravel with limited diagnostic information. A reporting failure preserves the operation result.

- Acceptance queries and retries now match the exact morph type and subject ID. Database collations that ignore case or accents could cause one subject to receive another subject’s decision. No migration is required.
