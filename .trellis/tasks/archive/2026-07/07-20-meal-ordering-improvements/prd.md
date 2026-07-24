# 点餐系统多项优化与功能增强

## Goal

修复菜单管理和点餐流程的缺陷与功能缺失，优化管理端与员工端的 UI 布局，新增管理员代点餐能力。

## Background

项目为 PHP (Yii3-like) + Vue3 (Element Plus) 单体应用，涵盖菜单管理、供应商管理、用户管理、点餐与记录查询。

**代码库关键路径**：
- 菜单管理后端：`src/MealMenu/MenuService.php`、`src/MealMenu/MenuRepository.php`、`src/MealMenu/MenuRule.php`
- 菜单管理前端：`public/static/app/menus.js`
- 点餐后端：`src/MealOrder/OrderService.php`、`src/MealOrder/OrderRepository.php`、`src/MealOrder/OrderFilter.php`
- 点餐前端：`public/static/app/ordering.js`、`public/static/app/orders.js`
- 路由：`config/common/routes.php`
- 样式：`public/static/app/app.css`
- 登录跳转：`public/static/app/login.js`

## Requirements

### R1: 菜单管理增加删除功能

仅允许删除草稿（未发布）的菜单。已发布菜单需先撤回。

**证据**：
- `MenuService` 无 delete 方法，`MenuRepository` 无对应 SQL
- `menus.js` 无删除按钮
- `WeekAction` 返回的 `live_status` 可区分草稿/已发布

**需求规格**：
- 后端：新增 `DELETE /api/meal-menus/{id}`，需 AdminMiddleware
- `MenuService::delete($id, $userId)`：仅 `live_status IS NULL` 时可删，同时清理 `items` 和 `slot`（若 slot 下无其他菜单）
- 前端：草稿菜单旁显示删除按钮（红色图标或文字），二次确认弹窗

### R2: 管理端紧急发布/取消按钮缺失

管理员前端 `menus.js` 仅有"发布"和"撤回"按钮，没有紧急操作入口。

**证据**：
- 后端 `EmergencyPublishAction` 和 `EmergencyCancelAction` 存在
- 路由 `POST /api/meal-menus/{id}/emergency-publish` 和 `/api/meal-menus/{id}/emergency-cancel` 已配置
- `menus.js` 未实现 `emergencyPublish()` 和 `emergencyCancel()` 函数及对应按钮

**需求规格**：
- 前端新增 `emergencyPublish(menu)` 和 `emergencyCancel(menu)` 方法
- 已发布且已过截止日期的菜单显示"紧急更新"和"紧急取消"按钮（含原因输入弹窗）
- 按钮置灰/禁用条件：仅已发布菜单可操作；已撤回的不再显示

### R3: 员工点餐界面排版紧凑化

1920×1080 分辨率下点餐区域需滚动，影响效率。

**方案 A（紧凑化现有布局）**：
- 减小 `.ordering-day-card` 内边距：`padding: 14px 12px` → `padding: 10px 8px`
- 减小 meal row 高度：减小 `.ordering-meal-row` 的 min-height 和 padding
- 减小日期头部字号
- 缩小 `.ordering-week-tabs` 高度
- 目标：1920×1080 下点餐面板区域（含本周 7 天卡片 + 下方编辑器）不超出视口

### R4: "主菜 1 选 1" 改为 "主菜 N 选 1"

规则类型 4（MAIN_MEAT_VEGETABLE）硬编码主菜为 1 选 1，需支持可配置的 N 选 1。

**证据**：
- `MenuRule::TYPE 4` + `requiredCount()` 固定返回 1
- `MenuRule::description()` 写死"主菜 1 选 1"
- `MenuRule::TYPES` 数组写死
- `MenuService::saveDraft` 未处理 `main_count`
- 前端 `menus.js` RULES 数组写死

**需求规格**：
- 数据库 `oa_meal_menus` 新增 `main_count` 字段（INT, DEFAULT 1）
- `MenuRule` 新增 `$mainCount` 属性，默认 1
- `MenuRule::create()` 验证 `mainCount ≥ 1`
- `MenuRule::description()` 动态生成"主菜 N 选 1"
- `MenuService::saveDraft` 接收并使用 `main_count`
- 前端 `menus.js` 表单增加主菜数量输入（规则类型4时显示）
- `ordering.js` 点餐校验支持 N 选 1 限额

### R5: 忽略（用户取消）

### R6: "历史"按钮样式优化

文字与边框无间距。

**证据**：
- `orders.js` 模板：`<el-button link type="primary">历史</el-button>`
- `link` 类型按钮无水平内边距

**需求规格**：
- 改为普通样式或添加 CSS：`padding: 0 10px`，或去掉 `link` 改用 `text` 样式

### R7: 点餐记录默认筛选当前用户

**证据**：
- `orders.js` 的 `onMounted` 直接调用 `load()`，无默认过滤
- `OrderFilter` 无 `userId` 字段
- `OrderRepository::list` 的 WHERE 条件无 `user_id`

**需求规格**：
- `OrderFilter` 新增可选 `?int $userId`
- `OrderRepository::list` 的 `where()` 增加 `user_id` 条件
- `ListAction` 接收 `user_id` 查询参数
- `orders.js` 默认加载时传 `user_id = App.user.id`
- 管理员可见"仅看自己/查看全部"切换

### R8: 登录后跳转点餐记录页

**证据**：
- `login.js:9`：`location.href = App.urls.ordering`
- `login.js:33`：登录成功后 `location.href = App.urls.ordering`

**需求规格**：
- 将 `App.urls.ordering` 改为 `App.urls.orders`

### R9: 管理员代点餐

管理员帮指定员工创建/修改点餐记录。

**需求规格**：
- 管理端新增"代点餐"入口（菜单管理页或独立入口）
- 选择目标员工、日期、餐次、供应商、菜品后提交
- `SaveAction` / `OrderService::save` 接受可选 `?int $targetUserId`（仅管理员可传入非空值）
- 修订记录中 `actor_user_id` 记录操作人，`user_id` 记录被代点人

## Acceptance Criteria

- [ ] R1: 草稿菜单可删除，已发布菜单不显示删除按钮
- [ ] R2: 管理员可见"紧急更新"和"紧急取消"按钮，含原因弹窗
- [ ] R3: 1920×1080 下点餐面板区域一屏内可见，无需垂直滚动
- [ ] R4: 菜单规则4支持配置主菜数量 N（≥1），前端点餐正确校验
- [ ] R6: "历史"按钮文字有合理水平内边距
- [ ] R7: 打开点餐记录时默认仅显示当前用户记录
- [ ] R8: 登录后跳转到 `/orders`
- [ ] R9: 管理员可为指定员工点餐，修订记录含操作人和被代点人

## Out of Scope

- 单个菜单项的增删改
- 移动端排版优化
- 菜单审批/审核流程
- 批量点餐

## Technical Notes

- 数据库需新增 migration：`oa_meal_menus.main_count`
- R4 变更同时影响 `MenuRule`、`MenuService`、`OrderSelectionValidator`、前端 `menus.js`、`ordering.js`
- R7 涉及 `OrderFilter`、`OrderRepository::list`、`ListAction`、`orders.js`
- R9 需在 `SaveAction` 中增加管理员权限判断
