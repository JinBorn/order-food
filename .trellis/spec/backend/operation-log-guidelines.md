# Operation Log Guidelines

## 1. Scope / Trigger

Use this contract when changing the audit-log middleware, the log table, the admin query page, or when ADDING ANY NEW WRITE ROUTE to `/api` (the action-name mapping must be updated in the same change).

The operation log is an append-only audit trail recorded by a group-level middleware. It must never alter business behavior: a logging failure is swallowed; a business exception passes through untouched.

## 2. Signatures

```php
OperationLog::ROUTE_ACTIONS / ROUTE_MODULES / MODULES / SENSITIVE_KEYS
LogRecorder::record(array $row): void          // never throws
LogFilter::fromQuery(array $query): self       // default last 7 days, cap 92 days, page_size <= 100
LogService::list(LogFilter $f): array          // items + total + page + page_size + module_options
OperationLogMiddleware::process(...)           // group-level, inside ApiExceptionMiddleware
```

HTTP contracts:

```text
GET /api/operation-logs        (AdminMiddleware, api.operation-logs.list)
GET /logs                      (page shell, page.logs)
Table: oa_operation_logs       (no FKs; username/real_name/action stored as snapshots)
```

## 3. Contracts

- Middleware order in `config/common/routes.php`: `ApiExceptionMiddleware` is declared FIRST (outermost), `OperationLogMiddleware` SECOND (inner). Declared-first-runs-first; verified by smoke test (401 response is unified JSON AND a failure row exists).
- Only non-GET/HEAD/OPTIONS requests are recorded, with ONE exception: data-export GET routes listed in `OperationLog::LOGGED_GET_ROUTES` (currently `api.meal-summary.export`) ARE recorded — exporting is data exfiltration and must be audited. For whitelisted GETs the params digest captures the QUERY string (view + filter range) instead of the body, through the same sanitize/truncate pipeline. When adding any new export-style GET endpoint, register it in `LOGGED_GET_ROUTES` plus both mapping tables. The log query API itself is GET, not whitelisted, and never produces rows.
- Exception paths MUST rethrow: `catch AppException` → record(businessCode, message) → `throw $e`; `catch Throwable` → record(500) → `throw $e`. Swallowing breaks the unified JSON contract.
- `LogRecorder` wraps its insert in try-catch and only `logger->error`s on failure — a broken/renamed log table must not fail business requests (verified in e2e by RENAME TABLE).
- Actor resolution: `preUser` is read from session BEFORE handle (this is what makes logout attribution work); on success `preUser ?? currentUser()` re-reads so a successful login is attributed to the new user. Failed login rows have `user_id = NULL` and `username` = attempted name from body. Edge case (accepted): if logged-in user A posts login as B, the row is attributed to A (preUser wins).
- Params digest: read the body the same way `RequestInput` does (`(string) $request->getBody()` — PSR-7 `__toString` is idempotent, so the action still parses fine; regression-checked in e2e via a meal-order save whose publication validation fired). Sensitive keys (`password`, `new_password`, `old_password`, `password_confirm`, `confirm_password` — lowercase compare, recursive) become `***`; single values are truncated at 200 chars; if the whole JSON exceeds 2000 chars it is replaced by `{"_truncated":true}` (expected for menu bulk saves, not a bug).
- Route mapping: 24 write endpoints are mapped in `ROUTE_ACTIONS`/`ROUTE_MODULES` (count them from routes.php, not from docs — an earlier doc said 26 by miscounting two GETs). Unmapped routes still get recorded with the raw route name as fallback, but the admin page then shows an English route name — ADD THE MAPPING when adding a write route.
- Known boundary: the global CSRF middleware runs at application level (before routing), so 422 CSRF rejections never reach the group middleware and are not logged.
- All varchar columns are `mb_substr`-truncated to column width before insert. IP = REMOTE_ADDR, first X-Forwarded-For entry when present.
- Retention: keep forever, no cleanup mechanism (product decision 2026-07-24).

## 4. Validation & Error Matrix

| Condition | Result |
|---|---|
| Malformed dates / from > to | `400` |
| Range > 92 days inclusive | `400` |
| `module` not in MODULES / `result` not 0 or 1 | `400` |
| Unauthenticated query | `401` envelope |
| Non-admin query | `403` envelope |

## 5. Good / Base / Bad Cases

- Good: failed login stores attempted username, NULL user_id, and a `***`-masked password digest.
- Good: renaming the log table away leaves supplier creation returning `code=200` (recorder swallowed the failure).
- Base: a write request rejected by business validation produces a `result=0` row with the business code and Chinese message.
- Bad: catching an exception in the middleware without rethrowing (turns every failure into a silent 200-with-log).
- Bad: filtering GETs by route name instead of HTTP method (new read routes would get logged).
- Bad: adding a write route without updating `ROUTE_ACTIONS` (page shows raw route names).
- Bad: adding an export-style GET endpoint without registering it in `LOGGED_GET_ROUTES` (data leaves the system unaudited).

## 6. Tests Required

- Smoke (VM): unauthenticated POST with CSRF token → 401 unified JSON + one `result=0/code=401` row with correct route name/target; GET produces no row.
- e2e (validated 2026-07-25, 33/33 PASS): login success/failure/logout, user create/disable, supplier create (success rows); publish/order-save/order-cancel against nonexistent resources (failure rows, proves body parsing survives the middleware); password-change masking; non-admin 403; keyword query; RENAME-table business-continuity; cleanup by recorded ids.
- Viewport screenshots 2560/1440/768/390 via iframe driver page; Chrome needs `--no-proxy-server` when the OS proxy is on (503 otherwise).
- `node --check` logs.js/common.js; VM cs-fixer + psalm; migration up (and down only drops the log table).
