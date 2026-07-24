# 执行计划：点餐系统多项优化

## 实施顺序

按依赖关系和风险由低到高排列。每步完成后独立验证。

### Step 1: R8 登录跳转（无依赖，最小改动）

**文件**：`public/static/app/login.js`
- 第9行和第33行：`App.urls.ordering` → `App.urls.orders`

**验证**：登录后应跳转到 `/orders`

### Step 2: R6 历史按钮样式（无依赖，CSS 改动）

**文件**：`public/static/app/orders.js`
- 模板中历史按钮去掉 `link` 改为 `text`

**验证**：按钮文字有水平间距

### Step 3: R3 排版紧凑化（无依赖，CSS 改动）

**文件**：`public/static/app/app.css`
- 调整 `.ordering-day-card`、`.ordering-meal-row`、`.ordering-week-tabs` 的 padding/margin
- 调整字号和间距

**验证**：1920×1080 视口下点餐面板无需滚动

### Step 4: R7 默认筛选当前用户

**文件**：
- `src/MealOrder/OrderFilter.php` — 新增 `$userId`
- `src/MealOrder/OrderRepository.php` — `where()` 增加 user_id 条件
- `src/Web/MealOrder/ListAction.php` — 接收 `userId` 参数
- `public/static/app/orders.js` — 默认传当前用户 ID

**验证**：
1. 普通用户打开 /orders 只看到自己的记录
2. 管理员可见全部或切换

### Step 5: R1 菜单管理删除功能

**文件**：
- `src/MealMenu/MenuService.php` — 新增 `delete()` 方法
- `src/MealMenu/MenuRepository.php` — 新增 `delete()` 方法
- `src/Web/MenuAdmin/DeleteAction.php` — 新建 Action
- `config/common/routes.php` — 新增 DELETE 路由
- `public/static/app/menus.js` — 新增删除按钮和方法

**验证**：草稿菜单可删除，已发布菜单无删除按钮

### Step 6: R2 紧急发布/取消按钮

**文件**：
- `public/static/app/menus.js` — 新增 `emergencyPublish`、`emergencyCancel` 方法 + 按钮

**验证**：已发布菜单旁显示紧急操作按钮，点击后弹出原因输入

### Step 7: R4 主菜 N 选 1（最大变更，涉及全栈）

**文件**：
- 数据库 migration：`ALTER TABLE oa_meal_menus ADD COLUMN main_count ...`
- `src/MealMenu/MenuRule.php` — 新增 `$mainCount`，更新 `create/description/fromRow/requiredCount/TYPES`
- `src/MealMenu/MenuService.php` — `saveDraft` 接收 `main_count`，`formatMenuRow` 输出
- `src/MealMenu/MenuRepository.php` — `upsertMenu` 含 `main_count`
- `src/MealOrder/OrderSelectionValidator.php` — 读取 main_count 校验
- `public/static/app/menus.js` — 表单新增 main_count，更新 RULES
- `public/static/app/ordering.js` — quotaState 适配 N 选 1

**验证**：
1. 管理员配置规则4的主菜数量 N 并发布
2. 员工点餐时只能选 N 个主菜

### Step 8: R9 管理员代点餐

**文件**：
- `src/MealOrder/OrderService.php` — `save()` 增加 `$targetUserId` 参数
- `src/Web/MealOrder/SaveAction.php` — 接收 `target_user_id`
- `public/static/app/menus.js` — 新增代点餐入口/弹窗

**验证**：
1. 管理员可代员工点餐
2. 修订记录中区分操作人与被代点人

## 验证命令

```bash
# PHP 语法检查
php -l src/MealMenu/MenuRule.php
php -l src/MealMenu/MenuService.php
php -l src/MealMenu/MenuRepository.php
php -l src/MealOrder/OrderFilter.php
php -l src/MealOrder/OrderRepository.php
php -l src/MealOrder/OrderSelectionValidator.php

# 数据库迁移（预览）
# 手动执行 ALTER TABLE 或通过 migration 脚本
```

## 高风险文件

- `src/MealMenu/MenuRule.php` — R4 核心，影响所有与规则4相关的逻辑
- `src/MealOrder/OrderSelectionValidator.php` — 需同时适配新旧快照
- `src/MealOrder/OrderService.php` — R9 权限判断需谨慎

## 回滚点

- Step 1-3：纯前端，git revert 即可
- Step 4：新增参数可空，回滚只删前端默认值
- Step 5：无数据库变更，回滚删路由和代码
- Step 6：纯前端
- Step 7：需回滚数据库字段 + 代码
- Step 8：纯后端 + 前端
