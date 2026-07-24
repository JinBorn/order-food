# Meal Menu Guidelines

## Scenario: Menu Edit Date and Week Projection

### 1. Scope / Trigger

This contract applies when an administrator saves, edits, or copies meal menus and when the admin UI reads a weekly projection. Menu editability is based on the real meal date, not the employee ordering deadline.

### 2. Signatures

```php
MealDatePolicy::isPast(DateTimeImmutable $mealDate): bool
MealDatePolicy::assertEditable(DateTimeImmutable $mealDate): void
MenuService::saveDraft(array $input, int $userId): array
MenuService::copyMenu(int $sourceMenuId, string $targetDate, ?int $targetMealType, int $userId): array
MenuService::week(string $start): array
```

Existing HTTP signatures remain unchanged:

```text
PUT  /api/meal-menus
POST /api/meal-menus/copy
POST /api/meal-menus/copy-week
GET  /api/meal-menus/week?start=YYYY-MM-DD
```

### 3. Contracts

- Time zone: `Asia/Shanghai`.
- A menu date is editable when `meal_date >= today`.
- Passing the employee ordering deadline does not prevent an administrator from saving a draft.
- `saveDraft()` is the shared write boundary for create and edit.
- `copyMenu()` validates the target date before checking or writing the target slot; `copyWeek()` inherits the rule through `copyMenu()`.
- Weekly meal arrays always contain exactly three entries in order: breakfast (`1`), lunch (`2`), dinner (`3`).
- A meal with no menus has status `no_service`. Explicit no-service records remain distinguishable through `slot.service_status === 2`.

### 4. Validation & Error Matrix

| Condition | Result |
|---|---|
| `meal_date < today` on save/edit | `BusinessException('过去日期不能录入或修改菜单')` |
| copy target `< today` | same business error |
| `meal_date === today` | allowed for all three meal types |
| future date after ordering cutoff calculation | draft save remains allowed |
| invalid date format | existing `ValidationException('日期格式必须为 YYYY-MM-DD')` |
| no menu exists for a meal | weekly status is `no_service` |

### 5. Good / Base / Bad Cases

- Good: On July 17, an administrator saves breakfast, lunch, or dinner for July 17 or later.
- Base: A future meal has no menu; the weekly projection shows `no_service`, and the UI offers “录入菜单”.
- Bad: On July 17, a direct API call tries to save or copy a menu to July 16; the service rejects it even if the frontend is bypassed.

### 6. Tests Required

- Unit: yesterday is rejected with the exact business message.
- Unit: today is not past and `assertEditable()` does not throw.
- Unit: tomorrow is not past and `assertEditable()` does not throw.
- Static analysis: `MenuService` constructor injection and all new policy calls pass Psalm.
- UI/contract review: weekly meals remain ordered `1, 2, 3`; empty meals render as default no-service while explicit no-service can still be restored.

### 7. Wrong vs Correct

#### Wrong

```php
// The ordering deadline is a different business rule and may already be past.
if ($this->deadlines->isPast($deadline)) {
    throw new BusinessException('不能录入菜单');
}
```

#### Correct

```php
$mealDate = $this->date($inputDate);
$this->mealDates->assertEditable($mealDate);
```

The dedicated policy prevents ordering cutoff changes from accidentally changing administrator menu editability.

---

## Scenario: Main Dish N Choose 1 Menu Rule

### 1. Scope / Trigger

This contract applies when saving, publishing, copying, or projecting menus using `MenuRule::MAIN_MEAT_VEGETABLE` (`rule_type=4`).

### 2. Signatures

```php
MenuRule::create(int $type, ?int $chooseCount, ?int $meatCount, ?int $vegetableCount): MenuRule
MenuRule::validateCounts(array $counts): void
MenuService::saveDraft(array $input, int $userId): array
```

HTTP payload for `PUT /api/meal-menus` keeps `rule_type`, `choose_count`, `meat_count`, `veg_count`, and `items`. It must not require a `main_count` field for `rule_type=4`.

### 3. Contracts

- `rule_type=4` means `主菜 N 选 1 + X 荤 X 素`.
- Menu editors may enter any positive number of main-dish candidates.
- Publishing validates at least one main-dish candidate, at least the configured meat count, and at least the configured vegetable count.
- The menu rule description should not imply that administrators configure a fixed `main_count`.
- A legacy database column named `main_count`, if present, is ignored by the rule contract and should not be projected as editable UI state.

### 4. Validation & Error Matrix

| Condition | Result |
|---|---|
| `rule_type=4` and `meat_count < 1` or `veg_count < 1` | existing positive-count validation error |
| `rule_type=4` and no main-dish candidate exists at publish time | candidate-count validation error |
| `rule_type=4` and two or more main-dish candidates exist | allowed |

### 5. Good / Base / Bad Cases

- Good: A lunch menu has three main dishes, two meat dishes, and one vegetable dish; publishing succeeds for a `1 荤 + 1 素` rule.
- Base: A menu has exactly one main dish; publishing still succeeds.
- Bad: Reintroducing an editable `main_count` makes administrators think employees can select more than one main dish.

### 6. Tests Required

- Unit: `MenuRule::validateCounts()` accepts more than one main-dish candidate for `MAIN_MEAT_VEGETABLE`.
- Unit: `MenuRule::validateCounts()` rejects zero main-dish candidates for `MAIN_MEAT_VEGETABLE`.
- Frontend: `menus.js` does not send `main_count` and labels the main-dish textarea as candidates from which employees choose one.

### 7. Wrong vs Correct

#### Wrong

```php
MenuRule::create($type, $chooseCount, $meatCount, $vegetableCount, $mainCount);
```

This makes `N` look like an employee selection quota.

#### Correct

```php
MenuRule::create($type, $chooseCount, $meatCount, $vegetableCount);
```

For `rule_type=4`, `N` is the number of menu candidates. The employee quota is always one main dish.
