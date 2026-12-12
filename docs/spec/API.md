# HTTP and API contract

Public SSR routes separate from /admin and /api/v1. Same-origin admin session with CSRF on unsafe requests; external clients use scoped, expiring, revocable hashed tokens, OAuth Authorization Code + PKCE only after interoperable implementation. Public read API exposes published projection only. No external default publish, user management, extension install or arbitrary SQL. Every object operation intersects user grant, client scope and target.

| Method/path | Contract |
|---|---|
| GET /api/v1/public/content | published list by type/locale, cursor, bounded limit |
| GET /api/v1/public/content/{id} | published localized projection, ETag |
| GET /api/v1/content | authorized private list |
| POST /api/v1/content | create draft, 201 Location, Idempotency-Key |
| GET /api/v1/content/{id}/revisions/{revision} | scoped immutable revision |
| PATCH /api/v1/content/{id}/draft | If-Match required, validated changes, new revision |
| POST /api/v1/content/{id}/review | submit exact revision |
| POST /api/v1/content/{id}/publish | human publisher grant, exact revision and If-Match; not default external scope |
| POST /api/v1/media | bounded multipart, quarantine and validation |
| GET /api/v1/jobs/{id} | authorized safe progress, no internal errors |

JSON UTF-8; opaque UUID strings, ISO 8601 UTC, BCP47 locale, explicit null semantics. List envelope {data, next_cursor}; default limit 25, max 100; allowlist filters/sorts; opaque cursor bound to query. Error application/problem+json per RFC 9457: type, title, status, detail, instance, safe code and field errors; 400 malformed, 401 unauthenticated, 403 forbidden (404 when existence sensitive), 409 state conflict, 412 stale ETag, 422 invalid fields, 429 with Retry-After. 503 dependency unavailable without secrets. No sensitive payload logs. Idempotency keys scoped to actor+operation and request digest, conflicting reuse 409. Contract tests and OpenAPI 3.1 generated/validated alongside real endpoints; additive compatible changes within v1, breaking changes new version and migration guide.

References: https://spec.openapis.org/oas/v3.1.1 ; https://www.rfc-editor.org/rfc/rfc9457 ; https://www.rfc-editor.org/rfc/rfc9110 .
