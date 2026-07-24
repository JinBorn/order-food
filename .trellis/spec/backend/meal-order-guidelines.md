# Meal Order Guidelines

## 1. Scope / Trigger

Use this contract when changing employee ordering, order history, menu publication snapshots, or menu lifecycle operations that can invalidate existing orders.

The order boundary spans immutable menu publications, three normalized order tables, authenticated APIs, and the build-free Vue pages. A change is incomplete if storage, service validation, API projections, and UI state do not agree.

## 2. Signatures

```php
OrderService::save(
    int $userId,
    string $date,
    int $mealType,
    int $publicationId,
    array $selectedItemIds,
    int $expectedRevision,
): array

OrderService::cancel(int $userId, int $orderId, int $expectedRevision): array
OrderService::overview(int $userId): array
OrderService::list(OrderFilter $filter): array
OrderService::revisions(int $orderId): array

OrderMenuImpactService::needsReconfirmation(int $publicationId, ?int $actorUserId, string $reason): void
OrderMenuImpactService::cancelByMenu(int $publicationId, ?int $actorUserId, string $reason): void
OrderMenuImpactService::needsAdminAttention(int $publicationId, ?int $actorUserId, string $reason): void
```

HTTP contracts:

```text
GET  /api/meal-ordering/overview
PUT  /api/meal-orders/{date}/{mealType}
POST /api/meal-orders/{id}/cancel
GET  /api/meal-orders
GET  /api/meal-orders/{id}/revisions
```

Database tables:

```text
oa_meal_orders
oa_meal_order_items
oa_meal_order_revisions
```

## 3. Contracts

- Time zone is `Asia/Shanghai`; `now >= publication.deadline_at` is locked.
- One user/date/meal type has one order master row, enforced by a unique index.
- `expected_revision=0` is required for first submission. Every later write must match `revision_no` and increment it by one.
- Current/last selected items live in `oa_meal_order_items`; every submit, modify, cancellation, reconfirmation, and menu impact appends an immutable revision.
- Effective statistics include only `MealOrder::STATUS_ACTIVE`.
- All employee writes operate on the authenticated user's order. The all-orders API is read-only and does not grant cross-user write authority.
- The all-orders list reads the employee's current `real_name`/`username` and branch. Historical rows remain visible even if that employee is later disabled.
- Supplier, menu rule, deadline, and selected item history come from revision snapshots, not mutable draft rows.
- The three-week overview is sparse: return a meal only when a current publication exists or the current user has an associated order state that must remain visible.
- Menu publish/withdraw/emergency-cancel writes and their order impacts share one `ConnectionInterface::transaction()` boundary.
- New publication snapshots store the real menu-item database ID as `item_id`.
- Legacy publication snapshots without `item_id` are normalized only at the read boundary by `PublicationSnapshot::withStableItemIds()`. The generated ID is deterministic from publication ID and original item position; do not rewrite the immutable JSON row.
- For `MenuRule::MAIN_MEAT_VEGETABLE` (`rule_type=4`), employees must select exactly one main dish regardless of how many main-dish candidates the menu contains. Do not read a snapshot `main_count` field as a selection quota.

Order statuses:

```text
1 ACTIVE
2 CANCELLED_BY_USER
3 NEEDS_RECONFIRMATION
4 CANCELLED_BY_MENU
5 NEEDS_ADMIN_ATTENTION
```

## 4. Validation & Error Matrix

| Condition | Result |
|---|---|
| Publication is not current/live | `404`, `已发布菜单不存在或已失效` |
| Publication date/meal mismatches route | `400`, `菜单不属于当前日期餐次` |
| `now >= deadline_at` | `400`, `已超过点餐截止时间，订单已锁定` |
| Duplicate selected item ID | `400`, `不能重复选择同一道菜` |
| Item is absent from publication | `400`, `所选菜品不属于当前菜单` |
| Selection is under/over quota or wrong category | `400` with the exact rule description |
| `rule_type=4` selection contains zero or multiple main dishes | same quota validation error |
| `expected_revision` is stale | `400`, `订单已被更新，请刷新后重试` |
| User cancels another user's order | `403`, `只能取消自己的订单` |
| Menu was cancelled or requires admin attention | employee save/cancel is rejected |
| Pre-deadline replacement/withdrawal | active orders become `NEEDS_RECONFIRMATION` |
| Post-deadline emergency cancellation | active orders become `CANCELLED_BY_MENU` |
| Post-deadline emergency replacement | active orders become `NEEDS_ADMIN_ATTENTION` |

## 5. Good / Base / Bad Cases

- Good: A user selects the exact rule quota, saves revision 1, modifies with expected revision 1, and receives revision 2 while the master row remains unique.
- Good: A pre-deadline menu replacement commits the new publication and all affected `NEEDS_RECONFIRMATION` revisions atomically.
- Base: A meal has no publication and no user order; it is absent from the sparse overview.
- Base: A cancelled or invalidated order remains visible with its last item snapshot and explicit status.
- Good: A legacy publication without item IDs receives stable read-time IDs and can still be ordered.
- Bad: UI-generated counts are trusted without revalidating publication items and quotas in `OrderSelectionValidator`.
- Bad: The all-orders query filters out historical rows because the order owner is currently disabled.

## 6. Tests Required

- Unit: all four selection rules accept exact quotas and reject empty, duplicate, missing, wrong-category, under-count, and over-count selections.
- Unit: `MAIN_MEAT_VEGETABLE` rejects multiple main dishes even when the publication has multiple main-dish candidates.
- Unit: order state policy covers modify, reorder, reconfirmation, repeated cancellation, menu cancellation, and admin-attention states.
- Unit: legacy publication item IDs are positive, deterministic, and do not replace existing real IDs.
- Functional: unauthenticated overview and all-orders reads return the standard `401` JSON envelope.
- MySQL smoke/integration: publish → submit → modify → cancel → reorder → replace publication → `NEEDS_RECONFIRMATION` → reconfirm.
- MySQL assertions: one master row, sequential immutable revisions, current items replaced atomically, and filtered all-orders results return the current employee profile.
- Frontend: `node --check` for `common.js`, `ordering.js`, and `orders.js`; verify 390/768/1440 widths and `scrollWidth === clientWidth`.

## 7. Wrong vs Correct

### Wrong: use mutable menu items or reject every legacy snapshot

```php
$itemId = (int) ($snapshotItem['item_id'] ?? 0);
if ($itemId < 1) {
    throw new ValidationException('菜品标识不合法');
}
```

This breaks publications created before `item_id` was introduced.

### Correct: normalize once at the publication read boundary

```php
$snapshot = PublicationSnapshot::withStableItemIds($snapshot, $publicationId);
$selectedItems = $selectionValidator->validate($snapshot, $selectedItemIds);
```

### Wrong: publish first and update affected orders later

```php
$publicationId = $menus->publish(...);
$orderImpacts->needsReconfirmation($oldPublicationId, $userId, $reason);
```

### Correct: share one transaction

```php
$db->transaction(function () use (...) {
    $publicationId = $menus->publish(...);
    $orderImpacts->needsReconfirmation($oldPublicationId, $userId, $reason);
});
```
