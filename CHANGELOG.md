# Laravel Policies — Changelog

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## Unreleased

### Added

- Private PDF storage on configurable Laravel disks, basic content validation with PHP Fileinfo, streamed reads and SHA-256 verification.
- Creation, replacement and deletion of draft documents with stale version checks and file cleanup on failure. Storage and database operations can require reconciliation.
- Eloquent models for policies, localized versions and decisions by polymorphic subjects, with string-backed enums and JSON metadata.
- Automatically registered migrations for SQLite and MariaDB. Run `php artisan migrate` to create the tables. Foreign keys prevent cascading deletes and the history allows repeated decisions.
- Laravel provider discovery and optional configuration publishing with `policies-config`.
- English and Spanish translations under a configurable namespace.
- Infrastructure tests and a compatibility matrix targeting Laravel 10–13. Laravel 10 and 11 require isolated test exceptions for known security advisories.
