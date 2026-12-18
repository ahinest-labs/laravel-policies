# Laravel Policies — Changelog

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## Unreleased

### Added

- Eloquent models for policies, localized versions and decisions by polymorphic subjects, with string-backed enums and JSON metadata.
- Automatically registered migrations for SQLite and MariaDB. Run `php artisan migrate` to create the tables. Foreign keys prevent cascading deletes and the history allows repeated decisions.
- Laravel provider discovery and optional configuration publishing with `policies-config`.
- English and Spanish translations under a configurable namespace.
- Infrastructure tests and a compatibility matrix targeting Laravel 10–13. Laravel 10 and 11 require isolated test exceptions for known security advisories.
