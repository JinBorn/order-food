# Meal Order Rule And Record Filter Optimization

## Goal

Improve the meal ordering workflow in two places:

- Rule type `主菜 N 选 1 + X 荤 X 素` must let menu admins enter any number of main-dish candidates while employees always select exactly one main dish.
- The order records page must open scoped to the current user's records by default, while still allowing a quick switch to everyone records for meal pickup coordination.

## Confirmed Facts

- `MenuRule::MAIN_MEAT_VEGETABLE` is rule type `4` and is already labeled as `主菜 N 选 1 + X 荤 X 素` in backend and frontend constants.
- Existing dirty changes have already removed the stored/editable `main_count` field from menu save/publish payloads and changed order selection validation to require exactly one main dish.
- The order records API already accepts an optional `userId` query parameter through `src/Web/MealOrder/ListAction.php` and `src/MealOrder/OrderFilter.php`.
- The order records page currently initializes `filter.userId` to `App.user.id`, but it has no explicit user-facing control to switch between current-user records and all records.

## Requirements

1. For rule type `4`, menu admins can enter multiple main dishes; publishing requires at least one main dish, not an exact configurable main count.
2. For rule type `4`, employees must select exactly one main dish plus the configured meat and vegetable counts.
3. Remove or avoid any editable `main_count` UI/API dependency for rule type `4`; legacy database columns may remain unused for compatibility.
4. Opening the order records page defaults to the current user's records.
5. The order records page provides a clear toggle for `我的记录` and `全部记录`; choosing all records removes `userId` from the API query.
6. Resetting filters returns the order records page to `我的记录`, not all records.

## Acceptance Criteria

- [ ] A rule type `4` menu with two or more main dishes can be saved/published, and the displayed rule no longer implies a configurable fixed main-dish count.
- [ ] Order validation rejects selecting zero or multiple main dishes for rule type `4`, and accepts exactly one main dish with the configured meat/vegetable quantities.
- [ ] `public/static/app/orders.js` sends `userId=<current user id>` on initial load and after reset.
- [ ] Switching the record scope to all records reloads without a `userId` query parameter.
- [ ] Focused frontend syntax checks and relevant PHP unit checks pass.

## Out Of Scope

- Database migration to remove any legacy `main_count` column.
- Adding arbitrary employee/user picker filters beyond the requested current-user/all-records scope toggle.
- Changing order permissions or allowing non-admin users to modify/cancel other users' orders.
