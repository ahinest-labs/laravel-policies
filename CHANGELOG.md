# Laravel Policies — Changelog

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## v1.0.0 — 2026-12-18

### Features

- Legal policy catalog with versions by language, private PDF drafts, immediate or future effective dates, archiving and withdrawal. The package determines the current version in UTC without scheduled tasks.
- History of acceptance, refusal and withdrawal by subject and version. Queries distinguish explicit acceptance from satisfied requirements and list outstanding policies by language.
- Integration through `PoliciesContract`, the `Policies` facade and domain events after commit. Includes customizable Blade views, English and Spanish translations and an [optional REST API](API.md) with 26 routes.

### Security and performance

- Decision queries match each subject’s type and ID exactly. Database locks protect state transitions and idempotent retries.
- The catalog filters by language in SQL. MariaDB limits requirement checks to current versions. Delivery by ID uses fewer queries and streams the copy verified by size and SHA-256 in blocks of up to 64 KiB.
- Web routes and the viewer are enabled by default. The API is disabled. Review access before deployment. The application controls authentication, authorization, file scanning, cookies and regulatory compliance.

### Compatibility and limitations

- Laravel 10–13 and PHP from 8.1 according to the [compatibility matrix](README.md#requirements-and-compatibility). Laravel 10 and 11 no longer receive security fixes.
- Integration verified with SQLite and MariaDB 10.11, private local storage and S3-compatible storage through MinIO. AWS S3 was not tested directly.
- Storage and database writes do not share a transaction. If a committed write reports a cleanup or event delivery warning, reconcile its effects without repeating the operation.
