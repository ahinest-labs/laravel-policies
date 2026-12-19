# Laravel Policies REST API

[English](API.md) · [Español](API.es.md)

## Enable only the groups you need

The API is off by default. Set `POLICIES_API_ENABLED=true` to enable it. The default `POLICIES_API_PREFIX` is `api/policies`. The web routes have their own switch. Disabling the web routes leaves the API unchanged and vice versa.

| Group in `config/policies.php` | Environment switch | Default | Default middleware |
| --- | --- | --- | --- |
| `api.public` | `POLICIES_API_PUBLIC_ENABLED` | `true` | `['api']` |
| `api.acceptances` | `POLICIES_API_ACCEPTANCES_ENABLED` | `false` | `['api']` |
| `api.admin` | `POLICIES_API_ADMIN_ENABLED` | `false` | `['api']` |

For example, the following entries inside `api` use the application's session guard. Replace each middleware list in full. Keep the session and CSRF middleware for cookie authentication. Configure trusted hosts, proxies, TLS, CORS, rate limits and upload limits in the application and its server.

```php
'acceptances' => ['enabled' => true, 'middleware' => ['web', 'auth:web']],
'admin' => ['enabled' => true, 'middleware' => ['web', 'auth:web']],
```

For token clients use the application's existing guard and middleware. Both private groups require a persisted Eloquent `Authenticatable` resolved by the request, even with empty middleware. The application defines the Gates in the table. The package passes the authenticated subject and the current request to each Gate. A callback can omit the second parameter. Missing or denied abilities return 403. No roles, grants or guards are installed. For example, an application with a boolean `can_read_policies` property can authorize catalog administration in its provider.

The `me/*` routes use only the authenticated subject. Decision queries compare both the morph type and the subject ID byte for byte. History filters only narrow that subject’s own decisions.

```php
use Illuminate\Support\Facades\Gate;

Gate::define('policies.view', static fn ($user): bool => $user->can_read_policies === true);
```

Gate grants apply to the entire operation, including all records returned by a list. Restrict access accordingly. Review application-wide Gate hooks. Rebuild caches with `php artisan config:cache` then `php artisan route:cache` after changing route settings. Check for collisions with `php artisan route:list`.

## Routes

Append each path to `/api/policies`. The first row uses the prefix alone. Prepend `policies.api.` to each name. A trailing `?` denotes an optional field. Supply GET filters in the query string. Send writes as JSON objects with `Content-Type: application/json`, except for the two multipart uploads. Omit the body or send `{}` when there are no fields. Unknown fields and query parameters on writes are rejected.

| Method and path | Name suffix | Parameters or result | Access or Gate |
| --- | --- | --- | --- |
| `GET /` | `index` | `locale?` • Current catalog | Public |
| `GET {code}/{locale}` | `show` | Current version or 404 | Public |
| `GET versions/{id}/pdf` | `pdf` | Current version PDF if `web.inline_pdf` is enabled | Public |
| `GET versions/{id}/download` | `download` | Current version PDF as an attachment | Public |
| `GET me/pending` | `me.pending` | `locale` • Outstanding versions | Subject |
| `GET me/history` | `me.history` | `policy_id?`, `version_id?`, `action?`, `page?`, `per_page?` | Subject |
| `GET me/versions/{id}` | `me.versions.show` | Latest personal decision or `null` (current, no decision) or 404 | Subject |
| `POST me/versions/{id}/accept` | `me.versions.accept` | `metadata?` • Accept | Subject |
| `POST me/versions/{id}/decline` | `me.versions.decline` | `metadata?` • Decline | Subject |
| `POST me/versions/{id}/withdraw` | `me.versions.withdraw` | `metadata?` • Withdraw acceptance | Subject |
| `GET admin/policies` | `admin.policies.index` | `code?`, `is_active?`, `with_trashed?`, `page?`, `per_page?` | `policies.view` |
| `POST admin/policies` | `admin.policies.store` | `code`, `name`, optional editable fields | `policies.create` |
| `GET admin/policies/{id}` | `admin.policies.show` | Policy including soft-deleted rows | `policies.view` |
| `PATCH admin/policies/{id}` | `admin.policies.update` | Editable fields only | `policies.update` |
| `DELETE admin/policies/{id}` | `admin.policies.destroy` | Soft delete | `policies.delete` |
| `POST admin/policies/{id}/restore` | `admin.policies.restore` | Restore | `policies.delete` |
| `GET admin/policies/{id}/versions` | `admin.versions.index` | `locale?`, `status?`, `page?`, `per_page?` | `policies.versions.view` |
| `POST admin/policies/{id}/versions` | `admin.versions.store` | Multipart • `title`, `version`, `locale`, `file` | `policies.versions.manage` |
| `GET admin/versions/{id}` | `admin.versions.show` | Version and state | `policies.versions.view` |
| `POST admin/versions/{id}/document` | `admin.versions.replace` | Multipart • `file` | `policies.versions.manage` |
| `GET admin/versions/{id}/download` | `admin.versions.download` | Verified PDF in any state | `policies.versions.view` |
| `DELETE admin/versions/{id}` | `admin.versions.destroy` | Delete draft | `policies.versions.manage` |
| `POST admin/versions/{id}/publish` | `admin.versions.publish` | `effective_at?` • Publish | `policies.versions.publish` |
| `POST admin/versions/{id}/archive` | `admin.versions.archive` | Archive | `policies.versions.publish` |
| `POST admin/versions/{id}/withdraw` | `admin.versions.withdraw` | Withdraw publication | `policies.versions.publish` |
| `GET admin/versions/{id}/verify` | `admin.versions.verify` | `data.valid` • Integrity check | `policies.versions.view` |

## Field reference

- `{id}` is the positive policy or version ID indicated by the path (1–19 decimal digits, no leading zeros, within PHP’s integer range). Use the exact version ID presented to the subject. A stale acceptance or decline returns 409. A prior acceptance can still be withdrawn. A repeated identical decision returns the existing entry under the usual domain rules. Without a personal decision, the detail endpoint returns `null` for current versions and 404 for other versions.
- In `me/versions/{id}`, the detail request and all three decision actions return the same 404 for an unknown ID, a draft, a future publication or a publication cancelled before its effective date when the subject has no personal history. Accepting or declining a publication superseded or withdrawn after its effective date still returns 409. Withdrawal requires a personal acceptance and remains idempotent.
- For `{code}`, use `PolicyCode::segment()`. Keep ASCII letters, digits, underscores and hyphens as-is. Encode other codes as `~` followed by lowercase hexadecimal UTF-8 bytes. The JSON code is the original value. Locales such as `es`, `en-US` or `zh_Hant` are normalized without fallback.
- `page` defaults to 1 (1–1,000,000), `per_page` to 20 (1–100). The history is newest first. Filter by `accepted`, `declined` or `withdrawn`. Version status accepts `draft`, `published`, `archived` or `withdrawn`. Policy query flags take 0 or 1. Soft-deleted policies are omitted from lists by default.
- Policy creation requires a unique immutable `code` (1–100 characters) and `name` (1–255). Editable fields are `name`, nullable `description` (up to 65,535 UTF-8 bytes) and JSON booleans `is_active`, `requires_acceptance`, `requires_reacceptance`. Deletion keeps the code reserved.
- Upload a PDF as `file` using `multipart/form-data`. Creating a draft also requires `title` (1–255 characters), `version` (1–50 characters) and `locale`. Only drafts can be replaced or deleted. Publication is immediate unless given an ISO date with seconds and UTC offset, e.g. `2027-06-01T10:00:00Z`. The start must be at or after publication. Only a noncurrent publication can be archived.
- `metadata` accepts a JSON array, object or null, up to 8,192 bytes once serialized by Eloquent. Keep it minimal and treat its contents as untrusted. Never send `acceptable_type`, `acceptable_id`, `user_id`, `recorded_at`, `ip_address` or `user_agent`, including inside metadata. The server supplies the time. The API reads IP and User Agent (up to 1,024 UTF-8 bytes) only when `record_ip` and `record_user_agent` respectively are enabled. Both default to false.

## SPA workflow

```bash
curl https://example.test/api/policies/terms/es
```

```json
{
  "data": {
    "id": 42,
    "code": "terms",
    "title": "Condiciones",
    "locale": "es",
    "version": "2",
    "effective_at": "2026-03-01T10:00:00+00:00",
    "links": {
      "pdf": "https://example.test/api/policies/versions/42/pdf",
      "download": "https://example.test/api/policies/versions/42/download"
    }
  }
}
```

```bash
curl -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"metadata":{"channel":"spa"}}' https://example.test/api/policies/me/versions/42/accept

curl -H "Authorization: Bearer $ADMIN_TOKEN" -F 'file=@terms.pdf' \
  -F 'title=Condiciones' -F 'version=3' -F 'locale=es' \
  https://example.test/api/policies/admin/policies/7/versions
```

Keep the presented ID until the user decides. On 409 refresh the catalog and present the document again before submitting a fresh decision. Send application credentials and the required CSRF header for session requests. Never put tokens in URLs. Use the supplied PDF links. With bearer authentication and protected links, fetch the PDF with the authorization header. A disabled viewer returns 404 and a null `pdf` link. Download remains available. When the public group is disabled both pending links are null.

PDF routes return `application/pdf` without a JSON wrapper. Public routes require the current ID for the policy and language. A superseded ID returns 404. The administrative download permits any state with the required Gate. If preparation of the verified copy fails, the API returns 503.

Successful JSON reads, updates, transitions and decisions return 200 with `data`. Creating policies and drafts returns 201. Deletion returns 204 with no body, subject to the post-commit warnings below. A paginated history looks like this.

```json
{
  "data": [
    {
      "id": 83,
      "version_id": 42,
      "action": "accepted",
      "recorded_at": "2026-03-02T09:30:00+00:00"
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 20,
    "last_page": 1,
    "total": 1
  }
}
```

## Errors and confirmed writes

Errors on matched routes contain a stable `error.code` and localized `error.message` (English or Spanish according to Laravel). Branch on the code. Routing failures and upstream middleware can use the application's own format.

```json
{
  "error": {
    "code": "forbidden",
    "message": "Access denied."
  }
}
```

| HTTP | Code | Meaning |
| --- | --- | --- |
| 401 | `unauthenticated` | Missing persisted authenticated subject |
| 403 | `forbidden` | Missing or denied ability |
| 404 | `not_found` | Resource missing or unavailable to this route or subject |
| 409 | `conflict` | Version no longer current, state or concurrency conflict |
| 422 | `invalid_input` | Invalid input or reserved code |
| 429 | `rate_limited` | Rate limit exceeded |
| 500 | `request_failed` | Internal error |
| 503 | `unavailable` | Storage, integrity or service unavailable |

When converting exceptions to JSON, the API preserves supplied `WWW-Authenticate` on 401, `Allow` on 405, `Retry-After` on 429 and 503, and supported rate limit headers on 429. It keeps `application/json`, `nosniff` and `private, no-store`. The application controls authentication methods and limits.

**On a confirmed write with warnings, do not repeat the operation.** HTTP 200 replaces the normal success response, including after deletion. Refresh the resource or list and reconcile listener effects (`event_failed`) or obsolete files (`cleanup_failed`). Both warnings may appear. A failed operation whose compensation also fails returns 503 without confirmation. Investigate uncertain results before retrying.

```json
{
  "data": null,
  "committed": true,
  "retryable": false,
  "warnings": [
    {
      "code": "event_failed",
      "message": "Write committed. Event delivery failed. Do not retry the operation."
    }
  ]
}
```

Keep storage and temporary files private. Each PDF request needs a full read and temporary space for a SHA-256 verified copy. Publication or replacement changes can interrupt delivery after headers have been sent. Validate length on the client. A checksum does not detect malicious PDF content. Review files and disable inline viewing for untrusted material. See the [storage and web guidance](README.md#configuration).
