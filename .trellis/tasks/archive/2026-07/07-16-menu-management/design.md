# 菜单管理模块 — 技术设计

## 1. 范围与边界

本任务新增菜单领域，不修改 `oa_users` 既有结构，复用当前项目已经实现的登录态、管理员中间件、统一 JSON 响应、异常处理、Yii3 页面壳、Vue 3 与 Element Plus 静态资源。

本任务负责：

- 供应商资料维护。
- 按自然周维护任意未来日期的早餐、午餐、晚餐菜单。
- 菜单草稿、按天批量发布、按供应商独立发布、撤回、紧急发布、紧急取消和系统自动版本留存。
- 四类选餐规则的数据表达与发布校验。
- 已发布菜单读取 API，供后续点餐管理模块使用。
- 供应商管理页、整周菜单管理页和员工视角预览。

本任务不负责员工提交点餐、订单修改/取消、已点结果、汇总、通知和费用结算。

## 2. 领域模型

### 2.1 供应商

供应商是少量、可复用的稳定资料：

- `name`：必填、唯一。
- `status`：启用/停用；停用后不能用于新菜单，但历史菜单继续显示。
- `note`：可选备注。

不维护联系人、电话、地址和价格。

### 2.2 餐次槽位

一个餐次槽位由 `meal_date + meal_type` 唯一确定：

- `meal_type`：早餐、午餐、晚餐。
- 没有记录表示“尚未配置”。
- 明确标记后可表示“不供餐”，记录确认人和确认时间。
- 正常供餐时可关联一个或多个供应商菜单。

当前页面按单餐单供应商优化，但领域模型允许同一槽位存在多个供应商菜单。

### 2.3 供应商菜单

供应商菜单是实际发布单位，由 `餐次槽位 + 供应商` 唯一确定。每家供应商独立拥有：

- 一种选餐规则。
- 对应规则参数。
- 当餐菜品列表。
- 可选截止时间覆盖值。
- 草稿修订号和当前发布版本号。

同一餐次未来出现多家供应商时，各供应商可以使用不同规则并独立发布，不互相阻塞。

### 2.4 菜品

不建立菜品库。菜品只存在于某个供应商菜单草稿中：

- `name`：必填。
- `category`：普通菜、主菜、荤菜、素菜四选一。
- `note`：可选。
- `image_url`：可空预留字段；本任务不实现上传或文件存储。
- `sort_order`：显示顺序。

不包含价格、库存、限量和独立上下架状态。

### 2.5 选餐规则

规则用枚举 + 参数表达，不存储任意脚本或复杂规则 JSON：

| 规则 | 菜品类别 | 参数 | 发布校验 |
|---|---|---|---|
| 单选 | 普通菜 | 无 | 普通菜至少 1 个；后续必须恰好选 1 个 |
| 任选 X 个 | 普通菜 | `choose_count > 0` | 普通菜数量不少于 X |
| X 荤 X 素 | 荤菜、素菜 | `meat_count > 0`、`veg_count > 0` | 两类候选数分别满足配额 |
| 主菜 N 选 1 + X 荤 X 素 | 主菜、荤菜、素菜 | 主菜固定选 1，`meat_count > 0`、`veg_count > 0` | 主菜至少 1 个，荤素候选数分别满足配额 |

所有数量必须恰好选满；同一菜单菜品只能属于一个类别。

## 3. 数据库设计

新增迁移创建以下表，表名沿用现有 `oa_` 前缀；不修改已有迁移。

### `oa_meal_suppliers`

- `id` bigint 主键
- `name` varchar，唯一索引
- `status` smallint，0=停用，1=启用
- `note` varchar/text nullable
- `created_by`、`updated_by`
- `created_at`、`updated_at` timestamp

### `oa_meal_slots`

- `id` bigint 主键
- `meal_date` date
- `meal_type` smallint，1=早餐、2=午餐、3=晚餐
- `service_status` smallint，1=正常供餐、2=不供餐
- `no_service_confirmed_by`、`no_service_confirmed_at` nullable
- `created_at`、`updated_at`
- 唯一索引：`meal_date + meal_type`

不存在槽位记录即“尚未配置”，不额外存储该状态。

### `oa_meal_menus`

- `id` bigint 主键
- `slot_id`、`supplier_id`
- `rule_type` smallint
- `choose_count`、`meat_count`、`veg_count` nullable
- `deadline_override_at` timestamp nullable
- `draft_revision` int，用于避免并发覆盖
- `published_version_no` int nullable
- `created_by`、`updated_by`
- `created_at`、`updated_at`
- 唯一索引：`slot_id + supplier_id`

### `oa_meal_menu_items`

- `id` bigint 主键
- `menu_id`
- `name` varchar
- `category` smallint
- `note` varchar/text nullable
- `image_url` varchar nullable
- `sort_order` int
- `created_at`、`updated_at`
- 索引：`menu_id + category + sort_order`

该表表示当前可编辑草稿。保存菜单时在事务中同步更新菜单头和菜品。

### `oa_meal_menu_publications`

- `id` bigint 主键，供后续订单稳定引用
- `menu_id`
- `version_no` int
- `publication_status` smallint：已发布、已撤回、已取代、紧急取消
- `snapshot_json` JSON：供应商名称、日期、餐次、解析后的截止时间、规则、参数和有序菜品快照
- `is_emergency` smallint
- `change_reason` varchar nullable；紧急操作必填
- `published_by`、`published_at`
- `ended_by`、`ended_at` nullable
- 唯一索引：`menu_id + version_no`

发布时将完整菜单序列化为不可变快照，并更新 `oa_meal_menus.published_version_no`。管理员无需看到或维护版本号。后续点餐订单应引用 publication ID，而不是可变草稿菜单 ID。

## 4. 截止时间

- 默认规则：用餐日期前一天 16:00，时区 `Asia/Shanghai`，三个餐次一致。
- 周一自然计算为周日 16:00，不需要单独分支。
- `deadline_override_at` 仅在具体供应商菜单需要临时调整时填写。
- 发布快照保存解析后的绝对截止时间，避免未来默认规则变化影响历史菜单。
- 截止前：可普通发布、编辑后重新发布、撤回为草稿。
- 截止后：普通首次发布和普通撤回被阻止；只允许紧急发布、紧急变更或紧急取消，并要求原因。

## 5. 生命周期与发布

### 正常流程

1. 管理员在周视图选择日期和餐次。
2. 选择供应商、规则和配额，批量粘贴或单条维护菜品。
3. 保存草稿；系统校验字段但允许尚未达到发布条件。
4. 点击发布单个供应商菜单，或点击“发布当天菜单”。
5. 系统逐个校验当天供应商菜单；有效项独立发布，无效项返回明确错误，不回滚其他成功项。

### 重新发布

- 已发布菜单继续对员工读取 API 可见。
- 管理员编辑的是草稿数据，不会直接改变当前已发布快照。
- 再次发布生成新 publication，旧 publication 标记为已取代。

### 撤回与取消

- 截止前撤回：当前 publication 标记为已撤回，菜单恢复草稿状态。
- 截止后紧急取消：保留原 publication，记录取消状态、操作者和原因；后续点餐模块处理已提交订单和通知。

### 不供餐

- 餐次槽位可明确标记为不供餐。
- 若已有发布菜单，必须先按截止时间规则撤回或紧急取消，不能静默切换。

## 6. 复制规则

- 支持复制上一周整周菜单。
- 支持复制单个餐次到指定日期。
- 复制供应商、规则、配额、菜品、备注和排序。
- 不复制发布状态、历史版本、紧急原因和单次截止时间覆盖。
- 目标生成新草稿；目标已有草稿时需确认替换，已发布目标不能被普通复制覆盖。
- “不供餐”状态可由管理员选择是否随整周复制，默认不复制，避免节假日误用。

## 7. API 边界

所有接口沿用 `{code, message, data}`，管理接口使用 `AdminMiddleware`，员工读取接口使用 `AuthMiddleware`。

### 供应商管理

- `GET /api/meal-suppliers`
- `POST /api/meal-suppliers`
- `PUT /api/meal-suppliers/{id}`
- `PATCH /api/meal-suppliers/{id}/status`

### 菜单管理

- `GET /api/meal-menus/week?start=YYYY-MM-DD`
- `PUT /api/meal-slots/{date}/{mealType}/no-service`
- `PUT /api/meal-menus/{id}` 或按日期/餐次/供应商 upsert 草稿
- `POST /api/meal-menus/{id}/publish`
- `POST /api/meal-days/{date}/publish`
- `POST /api/meal-menus/{id}/withdraw`
- `POST /api/meal-menus/{id}/emergency-publish`
- `POST /api/meal-menus/{id}/emergency-cancel`
- `POST /api/meal-menus/copy-meal`
- `POST /api/meal-menus/copy-week`
- `GET /api/meal-menus/{id}/preview`

### 已发布菜单读取

- `GET /api/meal-menus/published?from=YYYY-MM-DD&to=YYYY-MM-DD`

返回最新有效 publication 快照、不供餐状态和未发布状态；不返回草稿。所有启用员工看到相同菜单，不按部门过滤。

## 8. 代码组织

沿用当前项目实际分层：

```text
src/MealMenu/
├── Supplier.php
├── MealSlot.php
├── Menu.php
├── MenuItem.php
├── MenuRule.php
├── SupplierRepository.php
├── MenuRepository.php
├── SupplierService.php
├── MenuService.php
├── MenuPublicationService.php
└── DeadlinePolicy.php

src/Web/SupplierAdmin/*Action.php
src/Web/MenuAdmin/*Action.php
src/Web/MenuQuery/*Action.php
src/Web/Page/SuppliersPageAction.php
src/Web/Page/MenusPageAction.php
```

Action 只负责读取/验证请求和调用 Service；事务、生命周期、复制、截止时间和规则校验全部位于领域 Service。

## 9. 管理页面

### 供应商管理页

- 名称、状态、备注。
- 新增、编辑、启用/停用。
- PC 表格、手机卡片，复用用户管理页面模式。

### 整周菜单管理页

- 默认定位下周，提供本周/下周/下下周快捷入口和任意周选择器。
- 周一至周日按天展示，每天包含早餐、午餐、晚餐状态卡片。
- 视觉采用 `docs/mockups/menu-design-c.svg` 方案：暖色渐变工作台、按日期独立卡片、餐次状态色块。
- 日期标题明确显示“周几 + 月日”，副标题自动汇总已发布、草稿和未配置餐次数量。
- 桌面端四列日期卡片，窄屏自动降为三列/两列；手机端单列纵向卡片，避免七列表格横向滚动。
- 编辑餐次时选择供应商、规则、配额；按类别批量粘贴每行一个菜名，也可单条编辑、删除和排序。
- 提供保存草稿、发布供应商、发布当天、复制餐次、复制上周、撤回、紧急发布/取消、员工视角预览。
- 常规操作不要求填写原因；只有紧急操作弹出简短原因输入框。

## 10. 一致性、并发与事务

- 保存草稿、复制、发布、撤回和紧急操作使用数据库事务。
- `draft_revision` 做乐观锁；若两个页面同时修改，后保存者收到“菜单已被其他人更新，请刷新”而不是静默覆盖。
- 日发布采用逐菜单独立事务，返回成功与失败列表，符合部分发布需求。
- 发布快照不可变；历史订单不会因草稿编辑或供应商改名而变化。

## 11. 兼容、回滚与后续扩展

- 全部为新增表、新增路由和新增代码；回滚迁移按外键依赖逆序删除新表，不触碰 `oa_users`。
- 当前页面只优化单餐单供应商，但表和 API 已支持多供应商。
- 当前每供应商每餐只允许一种规则；未来若需要多个方案，可在 `oa_meal_menus` 与 publication 之间新增方案层，不改变订单引用 publication 的原则。
- 图片仅保留 URL 字段；未来上传系统独立扩展。
- 后续点餐模块使用 publication ID、截止时间和规则快照创建订单，并实现本周只读、下周/下下周点餐界面。

## 12. 重要权衡

- 不建菜品库，换取低维护成本；通过菜单复制和批量粘贴补偿重复录入。
- 发布版本使用内部快照，保证历史一致性，但不向管理员暴露版本管理界面。
- 不引入通用规则引擎，四类规则使用固定枚举和少量参数，降低实现与维护复杂度。
- 不做 Excel、图片上传、价格、库存、限量、定向菜单和订单能力，保持模块边界清晰。
