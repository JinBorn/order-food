# 用户点餐模块 — 技术设计

## 1. 范围与交付边界

本任务以菜单 publication 为唯一可下单来源，交付一套共享订单领域和两个页面：

1. 员工三周点餐视图：本周、下周、下下周，按单个日期餐次独立提交，并以已发布餐次为稀疏展示单位。
2. 全员点餐记录表：所有登录员工可见，服务端分页、筛选、查看修订历史，只读他人订单。

两个页面共享订单唯一约束、状态机、修订历史、菜单版本联动和权限契约，因此保留为一个任务，不拆成互相依赖的子任务。

不包含管理员代点、汇总导出、通知、个人备注和取餐核销。

## 2. 数据流与边界

```text
Menu publication snapshot
  → Ordering overview（菜单状态 + 当前用户订单）
  → 用户选择 publication / supplier / items
  → OrderService 服务端重新校验
  → oa_meal_orders 当前状态
  → oa_meal_order_items 当前有效/最后选择
  → oa_meal_order_revisions 不可变历史
  → 三周视图 / 全员记录表 / 后续汇总
```

订单不读取可变菜单草稿。菜单、供应商、截止时间和菜品历史均来自不可变 publication；人员名称和部门通过 `user_id` 实时关联 `oa_users` 当前资料。

## 3. 菜单 publication 契约补充

现有 publication 菜品快照缺少条目标识。发布时为每个菜品补充：

```json
{
  "item_id": 123,
  "name": "红烧肉",
  "category": 3,
  "category_name": "荤菜",
  "note": "",
  "image_url": null,
  "sort_order": 0
}
```

`item_id` 只要求在单个 publication 快照内稳定。菜单草稿重新保存可产生新 ID；新 publication 是新契约，旧订单继续引用旧 publication 的 item ID 与快照。

## 4. 数据库设计

新增迁移，不修改既有迁移。表名使用 `{{%...}}` 支持 `DB_TABLE_PREFIX`。

### 4.1 `oa_meal_orders`

订单主记录，一名员工一个日期餐次最多一行：

- `id` bigint 主键。
- `user_id` int，关联 `oa_users.id`。
- `meal_date` date。
- `meal_type` smallint：1 早餐、2 午餐、3 晚餐。
- `publication_id` bigint nullable：当前/最后一次选择使用的 publication。
- `supplier_id` bigint nullable，便于全员列表筛选。
- `status` smallint。
- `revision_no` int，乐观锁与当前修订号。
- `created_at`、`updated_at` timestamp。
- 唯一索引：`user_id + meal_date + meal_type`。
- 查询索引：`meal_date + meal_type + status`、`supplier_id`、`updated_at`。

状态常量：

| 值 | 状态 | 是否有效统计 |
|---|---|---|
| 1 | `ACTIVE` 已点餐 | 是 |
| 2 | `CANCELLED_BY_USER` 用户已取消 | 否 |
| 3 | `NEEDS_RECONFIRMATION` 菜单更新待重新确认 | 否 |
| 4 | `CANCELLED_BY_MENU` 供餐已取消 | 否 |
| 5 | `NEEDS_ADMIN_ATTENTION` 截止后菜单变更待处理 | 否 |

### 4.2 `oa_meal_order_items`

保存主订单当前/最后一次菜品投影，便于列表和后续汇总：

- `id` bigint 主键。
- `order_id` bigint。
- `publication_item_id` bigint。
- `name`、`category`、`category_name`、`sort_order`：下单时快照。
- 唯一索引：`order_id + publication_item_id`。
- 索引：`order_id + category + sort_order`。

### 4.3 `oa_meal_order_revisions`

不可变修订历史：

- `id` bigint 主键。
- `order_id` bigint。
- `revision_no` int。
- `action` smallint：提交、修改、用户取消、重新确认、菜单失效、供餐取消、截止后菜单变更。
- `status` smallint：动作完成后的订单状态。
- `publication_id` bigint nullable。
- `snapshot_json` JSON：日期、餐次、供应商、publication 版本、截止时间、规则、所选菜品、动作原因。
- `actor_user_id` int nullable；系统菜单联动允许为空或记录菜单操作者。
- `created_at` timestamp。
- 唯一索引：`order_id + revision_no`。

人员姓名和部门不写入快照；历史列表实时关联用户当前资料。

## 5. 订单状态机

```text
无订单 ─提交→ ACTIVE
ACTIVE ─修改→ ACTIVE（revision + 1）
ACTIVE ─用户取消→ CANCELLED_BY_USER
CANCELLED_BY_USER ─重新提交→ ACTIVE
ACTIVE ─截止前撤回/重新发布→ NEEDS_RECONFIRMATION
NEEDS_RECONFIRMATION ─基于最新 publication 重新提交→ ACTIVE
ACTIVE ─菜单紧急取消→ CANCELLED_BY_MENU
ACTIVE ─截止后菜单紧急换版→ NEEDS_ADMIN_ATTENTION
```

- 任何员工操作都必须满足 `now < publication.deadline_at`；`now >= deadline` 立即锁定。
- 紧急发布标记不绕过截止时间。只有 publication 内的新截止时间仍在未来才可下单。
- 切换供应商等同修改，必须提交新 publication 与完整新选择。
- 状态 4、5 不提供管理员代操作入口。

## 6. 服务端选菜校验

`OrderSelectionValidator` 从 publication 快照恢复规则并校验：

1. publication 是该日期餐次当前有效版本。
2. publication 截止时间未到。
3. `selected_item_ids` 非空、无重复，且全部存在于该 publication。
4. 只能选择允许类别。
5. 单选：普通菜恰好 1 个。
6. 任选 X：普通菜恰好 X 个。
7. X 荤 X 素：荤、素分别恰好满足配额，不能混入其他类别。
8. 主菜组合：主菜恰好 1 个，荤、素分别恰好满足配额。

前端实时计数仅用于体验，服务端为最终权威。

## 7. 并发、幂等与事务

- 提交请求携带 `expected_revision`；新订单使用 `0`。
- 更新语句按 `id + revision_no` 条件执行，受影响行数为 0 时返回“订单已被更新，请刷新”。
- 同一用户/日期/餐次唯一索引防止双击创建重复主订单。
- 保存主订单、替换当前 items、写 revision 必须处于同一数据库事务。
- 可选支持前端生成 `request_id`；MVP 以唯一索引 + revision 乐观锁实现重复提交保护。

## 8. 菜单生命周期联动

新增 `OrderMenuImpactService`，只依赖订单 Repository，由 `MenuService` 在菜单状态变化时调用，避免订单 Service 反向依赖菜单 Service。

- 截止前撤回：旧 publication 的 `ACTIVE` 订单 → `NEEDS_RECONFIRMATION`。
- 截止前重新发布：旧 publication 的 `ACTIVE` 订单 → `NEEDS_RECONFIRMATION`。
- 截止后紧急取消：旧 publication 的有效订单 → `CANCELLED_BY_MENU`。
- 截止后紧急换版：旧 publication 的有效订单 → `NEEDS_ADMIN_ATTENTION`。
- 每次批量状态变更均写订单 revision。

菜单 publication 写入与订单影响更新应放在同一事务；任一步失败整体回滚，避免新菜单已发布但旧订单仍显示有效。

## 9. API 契约

全部复用统一 `{code,message,data}` 与 `AuthMiddleware`。

### 9.1 三周点餐

`GET /api/meal-ordering/overview`

- 服务端按 `Asia/Shanghai` 计算本周周一至下下周周日。
- 返回按周分组的稀疏餐次集合，只包含当前存在可见 publication 的餐次，以及当前用户已有订单但 publication 已撤回、取消或换版的餐次。
- 未发布或明确不供餐且当前用户没有关联订单的餐次不返回展示项；没有任何展示餐次的日期不生成日期卡片。
- 每个有效 publication 返回供应商、规则、截止时间、菜品和当前用户订单投影。

`PUT /api/meal-orders/{date}/{mealType}`

```json
{
  "publication_id": 12,
  "selected_item_ids": [101, 102, 106],
  "expected_revision": 2
}
```

用于首次提交、修改、取消后重订和菜单更新后重新确认。

`POST /api/meal-orders/{id}/cancel`

```json
{ "expected_revision": 3 }
```

仅订单本人且截止前可调用。

### 9.2 全员记录

`GET /api/meal-orders`

查询参数：

- `page`，默认 1。
- `pageSize`，默认 50，最大 100。
- `keyword`：姓名优先、用户名回退的人员搜索。
- `branch`、`from`、`to`、`mealType`、`supplierId`、`status`。

默认不限制日期和状态，返回全部历史，按用餐日期倒序分页。所有启用员工可读。

`GET /api/meal-orders/{id}/revisions`

返回该订单不可变修订时间线。所有启用员工可读，不提供跨用户写操作。

## 10. 页面设计

### 10.1 员工点餐页 `/ordering`

- 采用方案 A“周卡片总览”，归档资产见 `design-assets.md`。
- 三周切换；每周整周视图，单餐独立操作。
- 只渲染存在 publication 或关联订单状态的日期/餐次；例如仅工作日午餐供餐时，显示周一至周五 5 张单午餐卡。
- 日期卡内不为未发布早餐、晚餐或不供餐餐次保留空白占位。
- 单供应商自动选中；多供应商必须主动选择。
- 切换供应商清空选择。
- 规则配额实时显示“已选/需选”，未满足时确认按钮禁用。
- 截止时间始终可见。
- PC 使用日期/餐次卡片与侧边选择面板；手机使用单列卡片和底部固定确认按钮。

### 10.2 全员点餐记录页 `/orders`

- 所有登录员工可访问。
- PC 使用分页表格；手机使用记录卡片，不依赖横向滚动。
- 字段：人员显示名、部门、日期、餐次、供应商、菜品、状态、更新时间。
- 筛选：人员、部门、日期、餐次、供应商、状态。
- 默认全部历史、全部状态、每页 50 条。
- 点击详情查看修订时间线；无编辑他人订单操作。

## 11. 代码组织

```text
src/MealOrder/
├── MealOrder.php
├── OrderRevision.php
├── OrderFilter.php
├── OrderRepository.php
├── PublishedMenuReader.php
├── OrderSelectionValidator.php
├── OrderService.php
└── OrderMenuImpactService.php

src/Web/MealOrdering/OverviewAction.php
src/Web/MealOrder/SaveAction.php
src/Web/MealOrder/CancelAction.php
src/Web/MealOrder/ListAction.php
src/Web/MealOrder/RevisionsAction.php
src/Web/Page/OrderingPageAction.php
src/Web/Page/OrdersPageAction.php

public/static/app/ordering.js
public/static/app/orders.js
```

## 12. 兼容、回滚与后续扩展

- 新增表可按 revision → items → orders 顺序回滚，不删除菜单 publication。
- 菜单 publication 新增 `item_id` 字段只扩充 JSON，不破坏现有消费者。
- 后续汇总直接读取 `ACTIVE` 主订单和规范化 items。
- 后续若增加补点窗口、管理员代点、通知或领取核销，应新增独立状态/权限，不复用普通员工提交接口。

## 13. 重要权衡

- 人员资料实时关联，满足用户要求，但历史部门会随调动变化。
- 菜单和选择使用不可变快照，保证历史餐品不漂移。
- 主表一餐一行便于拿餐；revision 表承担审计，不把每次修改平铺为多条订单。
- 默认不点餐，不为无操作创建记录，降低数据量和交互成本。
