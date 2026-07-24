# 设计文档：点餐系统多项优化

## 影响范围总览

| 需求 | 后端 | 前端 | 数据库 |
|------|------|------|--------|
| R1 删除菜单 | MenuService, MenuRepository, routes | menus.js | 无 |
| R2 紧急发布按钮 | 无 | menus.js | 无 |
| R3 排版紧凑化 | 无 | ordering.js, app.css | 无 |
| R4 主菜 N 选 1 | MenuRule, MenuService | menus.js, ordering.js | oa_meal_menus.main_count |
| R6 历史按钮样式 | 无 | orders.js | 无 |
| R7 默认筛选 | OrderFilter, OrderRepository | orders.js, ListAction | 无 |
| R8 登录跳转 | 无 | login.js | 无 |
| R9 管理员代点餐 | SaveAction, OrderService | menus.js 或新入口 | 无（复用现有字段） |

## 分层变更详情

### R1: 菜单删除

**后端**：
- `MenuService::delete(int $id, int $userId): void`
  - 查询菜单，无记录抛 NotFoundException
  - `live_status !== null` 抛 BusinessException（已发布不可删）
  - 开启事务：删除 `oa_meal_menu_items` WHERE menu_id = id，删除 `oa_meal_menus` WHERE id = id
  - 检查 slot 下是否还有其他菜单，无则删除 slot（或保留 slot 不自动删除以避免日期重建问题—选保留）
- `MenuRepository::delete(int $id): void` — 删除菜单和 items
- 路由：`DELETE /api/meal-menus/{id}` + AdminMiddleware → `Web\MenuAdmin\DeleteAction`

**前端**：
- `menus.js`：新增 `deleteMenu(menu)` 方法，调用 `DELETE /api/meal-menus/{menu.id}`
- 草稿菜单的 `.menu-inline-actions` 中增加删除按钮，`v-if="!menu.live_status"`（即未发布）
- 二次确认弹窗

### R2: 紧急发布按钮

**前端（menus.js）**：
- 新增 `emergencyPublish(menu)`：弹出输入原因对话框 → `POST /api/meal-menus/{menu.id}/emergency-publish { reason }`
- 新增 `emergencyCancel(menu)`：弹出输入原因对话框 → `POST /api/meal-menus/{menu.id}/emergency-cancel`
- 模板：已发布菜单（`menu.live_status === 1`）显示紧急按钮，与"撤回"按钮同在 `.menu-inline-actions` 区域

### R3: 排版紧凑化

**CSS（app.css）**：
- `.ordering-day-card`：padding 从 18px → 12px 10px
- `.ordering-day-card header`：margin-bottom 减小
- `.ordering-meal-row`：padding 减小，min-height 减小
- `.ordering-week-tabs button`：减小高度
- 可能需在 `@media (min-width: 1200px)` 下单独调整
- `.ordering-board` 保持三列 grid

**JS（ordering.js）**：
- 不需要 JavaScript 变更，纯 CSS 调整

### R4: 主菜 N 选 1

**数据库**：
```sql
ALTER TABLE oa_meal_menus ADD COLUMN main_count INT NOT NULL DEFAULT 1;
```

**后端**：
- `MenuRule`：
  - 新增 `public int $mainCount = 1`
  - `create()` 增加 `$mainCount` 参数，`TYPE === MAIN_MEAT_VEGETABLE` 时验证 ≥1
  - `description()`：`sprintf('主菜 %d 选 1 + %d 荤 + %d 素', $this->mainCount, $this->meatCount, $this->vegetableCount)`
  - `TYPES[self::MAIN_MEAT_VEGETABLE]` → `'主菜 N 选 1 + X 荤 + X 素'`
  - `fromRow()` 读取 `main_count`
  - `requiredCount(CATEGORY_MAIN)`：返回 `$this->mainCount ?? 1`
- `MenuService::saveDraft`：接收 `main_count` 参数
- `MenuRepository::upsertMenu`：`attributes` 包含 `main_count`
- `OrderSelectionValidator`：读取 publication snapshot 中的 `main_count` 并校验主菜数量

**前端**：
- `menus.js`：
  - form 新增 `main_count: 1`
  - 模板中 `v-if="form.rule_type === 4"` 增加主菜数量输入
  - `RULES[3].label` → `'主菜 N 选 1 + X 荤 + X 素'`
  - `saveDraft` 和 `saveAndPublish` 时传递 `main_count`
- `ordering.js`：
  - `quotaState` 处理主菜 N 选 1（当前硬编码 `main: 1` 需改为从 publication.rule 读取）

### R6: 历史按钮样式

**orders.js**：将 `<el-button link type="primary">历史</el-button>` 改为 `<el-button type="primary" text>历史</el-button>` 或加 CSS class

### R7: 默认筛选当前用户

**后端**：
- `OrderFilter`：新增 `public ?int $userId = null`
- `OrderFilter::create`：新增 `$userId` 参数
- `OrderRepository::where`：增加 `$filter->userId !== null` → `u.id = :userId`
- `ListAction`：新增 `$input->queryIntOrNull('userId')` 传入 filter

**前端（orders.js）**：
- `filter` reactive 新增 `userId: App.user ? App.user.id : null`
- 请求时将 `userId` 加入查询参数
- 非管理员用户不提供切换；管理员可见"仅看自己"开关

### R8: 登录跳转

**login.js**：`App.urls.ordering` → `App.urls.orders`（两处）

### R9: 管理员代点餐

**后端**：
- `OrderService::save` 签名改为 `save(int $userId, ..., ?int $targetUserId = null)`
  - 实际操作用户 id = `$targetUserId ?? $userId`
  - 若 `$targetUserId !== null && $targetUserId !== $userId`：需验证 `$userId` 是管理员
  - 修订记录中 `actor_user_id = $userId`，order 的 `user_id = 实际用户`
- `SaveAction`：`$input->queryIntOrNull('target_user_id')` 传入 `save`

**路由**：复用现有 `PUT /api/meal-orders/{date}/{mealType}`，不新增路由

**前端**：
- 在管理端新增"代点餐"入口（menus.js 或新建页面）
- 弹窗：选择员工下拉 + 日期 + 餐次 → 复用 ordering 的菜品选择逻辑 → 提交

## 兼容性与风险

- R4 数据库新增字段有默认值，向后兼容
- R4 的 `OrderSelectionValidator` 会读取 snapshot 中的 `main_count`，旧 snapshot 无此字段时默认 1
- R7 默认筛选仅影响前端请求行为，后端新增参数可选，不影响现有 API 调用
- R9 的 `SaveAction` 不改现有签名，仅增加可选参数

## 回滚考虑

- R4：数据库字段有默认值，回滚只需删字段
- R7/R8：纯逻辑/配置变更，无持久化影响
