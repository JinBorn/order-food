# Meal Summary Guidelines

## 1. Scope / Trigger

Use this contract when changing the admin meal-summary views (supplier dish counts, serving detail, per-user counts, missing list), their CSV exports, or the filter semantics they share.

The summary boundary is read-only aggregation over existing order/menu/user tables. It introduces no new tables and no migrations. A change is incomplete if the JSON view and its CSV export disagree, because both must come from the same service query.

## 2. Signatures

```php
SummaryFilter::fromQuery(array $query): self   // date_from/date_to/meal_type/branch/keyword
SummaryService::dishes(SummaryFilter $f): array
SummaryService::detail(SummaryFilter $f): array
SummaryService::users(SummaryFilter $f): array
SummaryService::missing(SummaryFilter $f): array
SummaryService::export(string $view, SummaryFilter $f): array{filename, headers, rows}
```

HTTP contracts (all GET, all behind `AdminMiddleware`, inside the `/api` group):

```text
GET /api/meal-summary/dishes
GET /api/meal-summary/detail
GET /api/meal-summary/users
GET /api/meal-summary/missing
GET /api/meal-summary/export?view=dishes|detail|users|missing
GET /summary            (page shell, page.summary)
```

## 3. Contracts

- Every view counts only `MealOrder::STATUS_ACTIVE` orders. Cancelled, needs-reconfirmation, and admin-attention orders never contribute to dish counts, detail rows, or per-user totals.
- `dishes`/`detail` start from orders and join users without filtering `u.status`: historical orders stay visible even if the employee is later disabled (same rule as the all-orders list).
- `users` starts from enabled users (`status=1`) with the order predicate inside the LEFT JOIN `ON` clause, so zero-count users keep their row. `SUM(bool)` over a LEFT JOIN yields NULL for no-match groups — always `COALESCE(..., 0)`; `COUNT(o.id)` is naturally 0.
- `missing` denominator is all enabled users (admins included). A meal slot enters the statistic only when it has a current publication (`p.publication_status = 1 AND p.version_no = m.published_version_no`, the same predicate as `PublishedMenuReader`) and is not suspended (`s.service_status = 1`). "Missing" means no ACTIVE order; `reason` is `未点餐` when no order row exists, otherwise `MealOrder::statusName()` of the non-active order.
- Date range defaults to today (Asia/Shanghai) and is capped at 62 days inclusive; `from <= to` and `meal_type ∈ {1,2,3}` are validated in `SummaryFilter`.
- CSV export dispatches to the same service method as the JSON view (single source of truth). Response is `text/csv; charset=UTF-8` with a UTF-8 BOM (`\xEF\xBB\xBF`), `Content-Disposition: attachment` with an ASCII-only filename `meal-summary-{view}-{from}_{to}.csv`, built via `fputcsv` on `php://temp` and returned through `Body::create()` — not `ApiResponse`. The dishes CSV appends one `合计` row per group.
- All SQL uses the `{{%oa_...}}` table-name template (real tables carry the `v2_` prefix; bare names hit the legacy system's tables in the same database).
- Frontend `summary.js` reuses `App.branchOptions()/App.branchName` for departments and triggers exports via `location.href` with the current filter query; the sidebar and mobile "more" drawer entries are admin-shell-only, and the mobile tabbar highlights "更多" for both `suppliers` and `summary`.

## 4. Validation & Error Matrix

| Condition | Result |
|---|---|
| Malformed `date_from`/`date_to` | `400`, validation message |
| `date_from > date_to` | `400` |
| Range longer than 62 days (inclusive) | `400`, `日期范围不能超过 62 天` |
| `meal_type` outside 1..3 | `400` |
| Unknown `view` on export | `400` ValidationException as JSON envelope |
| Unauthenticated | `401` JSON envelope |
| Authenticated non-admin | `403` JSON envelope |

## 5. Good / Base / Bad Cases

- Good: a cancelled order removes its dishes from counts, its detail row, and the user's totals, and the user reappears on the missing list annotated `用户已取消`.
- Good: suspending a slot (`service_status=2`) removes that meal from the missing statistic entirely.
- Base: a meal with no current publication produces no missing rows — nobody is "missing" for a meal that cannot be ordered.
- Bad: filtering `u.status` in dishes/detail joins (hides history of disabled employees).
- Bad: `SUM(o.meal_type = 1)` without COALESCE (NULL leaks into JSON for zero-count users).
- Bad: building the CSV from a separate query instead of the view's service method (view and export drift apart).

## 6. Tests Required

- Runtime e2e (validated 2026-07-24, 24/24 PASS): seed via SQL at a far-future date (today+40, collision-prechecked), real login via `/api/auth/login`, assert all four views, meal-type/branch/keyword filters, non-admin 403, CSV BOM bytes + header + row counts + `合计` row + unknown-view JSON error, then delete seeded rows by recorded ids and verify zero residue.
- Viewport screenshots via same-origin driver page with iframe-simulated widths (2560/1440/768/390): `documentElement.scrollWidth === clientWidth` on every width and on the missing tab.
- `node --check` for `summary.js` and `common.js`; VM-side `php-cs-fixer` and `psalm` for PHP changes.
