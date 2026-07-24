# 前端响应式与菜单交互优化 — 技术设计

## 1. 变更边界

本任务修改公共响应式 CSS、用户/供应商表格展示、菜单管理 Vue 页面和菜单领域日期校验。保留现有路由、数据库结构、菜单规则、供应商与权限契约。

主要文件：

- `public/static/app/app.css`
- `public/static/app/users.js`
- `public/static/app/suppliers.js`
- `public/static/app/menus.js`
- `src/MealMenu/MenuService.php`
- 新增一个可单元测试的菜单日期策略类及测试

## 2. 手机横向溢出

不只通过 `overflow-x: hidden` 掩盖问题，而是同时修正宽度来源：

- 移动端登录容器从 `100vw` 改为父容器 `100%`，避免滚动条宽度和浏览器最小视口导致额外宽度。
- 公共 flex/grid 子项增加 `min-width: 0` 和 `max-width: 100%`。
- Element Plus 输入、日期、数字输入、弹窗和工具栏子项限制在可用宽度内。
- `html/body/#app` 增加最大宽度保护；最终以页面 `scrollWidth <= clientWidth` 验证，而不是只看视觉截图。

## 3. PC 表格宽度

- `.table-card`、`.desktop-table` 和内部 Element Plus 表格统一 `width: 100%`。
- 供应商表格补充显式宽度；用户表格保留 `fit` 默认行为，操作列固定，其余 `min-width` 列共享剩余空间。
- 内容区仍遵循管理员壳层宽度，不突破侧栏和页面内边距。

## 4. 菜单周快捷选择

新增计算属性，将 `weekStart` 与“本周、下周、下下周”的周一日期比较：

```text
weekStart == monday(today + 0 weeks) -> 本周 active
weekStart == monday(today + 1 week)  -> 下周 active
weekStart == monday(today + 2 weeks) -> 下下周 active
其他日期                              -> 无 active
```

使用按钮类和 `type="primary"`/`plain` 表达选中态，不新增业务状态。

删除现有 `.week-nav` 日期范围与左右箭头。`shiftWeek()` 不再由模板使用并一并移除，避免顶部日期选择和中间翻页形成两套周导航。

## 5. 菜单日期可编辑策略

新增菜单日期策略，时区固定 `Asia/Shanghai`：

```text
meal_date < today -> 过去日期，禁止保存草稿和复制到该日期
meal_date >= today -> 允许管理员录入，包括已超过点餐截止时间的当天/未来菜单
```

后端在 `saveDraft()` 入口校验，因此创建、编辑和 `copyMenu()` 最终都会经过同一规则；`copyWeek()` 复用 `copyMenu()`。前端同步禁用过去日期的录入/编辑/复制入口并给出“日期已过期”的文字提示，但后端是最终约束。

该规则与点餐截止时间分离：截止时间仍约束普通发布/撤回，不能被复用为菜单录入过期判断。

## 6. 默认不供餐与固定餐次顺序

- `week()` 输出每天的餐次时显式按 `1, 2, 3` 组装，保证早餐、午餐、晚餐顺序不依赖数据库返回顺序。
- 没有菜单时状态按 `no_service` 返回；前端文案为“未录入菜单，默认不供餐”。
- 既有显式“不供餐”槽位通过 `slot.service_status === 2` 区分，仍可恢复供餐以兼容历史数据。
- 普通空餐次保留“录入菜单”入口（仅非过去日期可用），不再要求管理员先执行“恢复供餐”。

## 7. 复制餐次交互

以页面内状态替换 `ElMessageBox.prompt`：

- `copyDialogVisible`
- `copySourceMenu`
- `copyTargetDate`
- 约 `360px` 的 `el-dialog`
- `el-date-picker`，`value-format="YYYY-MM-DD"`
- `disabled-date` 禁止选择早于今天的日期

确认后调用现有 `POST /api/meal-menus/copy`，API 请求字段保持不变。

## 8. 按钮与悬浮反馈

- 快捷周：胶囊分段按钮，选中项使用品牌橙浅底/实色层级。
- 录入、保存、发布：主操作层级。
- 编辑、复制：次要文本或轻描边层级。
- 撤回：警告语义；不供餐/危险操作不使用品牌橙冒充状态色。
- 移除 `.menu-day`、`.meal-card` 的 `translateY`；hover 改为边框加深和轻量内外轮廓，不改变元素位置。
- 删除 `.week-nav` 相关模板与样式，菜单卡片直接承接顶部工具栏。

## 9. 兼容与回滚

- 不修改数据库，无迁移。
- 复制接口请求结构不变。
- 日期校验集中在服务层，可单独回滚策略注入和调用。
- CSS 与菜单模板改动可独立回滚，不影响菜单数据。
