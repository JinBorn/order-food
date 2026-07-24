# 前端 UI 统一改造

## Goal

根据父任务 `07-17-system-ui-design` 已确认的方案 C，统一改造点餐系统前端，使登录、管理员页面、员工页面在 PC、平板和手机上保持一致、精美、简单直观，并与 `public/logo.png` 品牌形象协调。

## Source Design

- 父任务：`.trellis/tasks/07-17-system-ui-design/`
- 全局设计规范：`.trellis/tasks/07-17-system-ui-design/design.md`
- 视觉方向：方案 C，暖色浅背景、圆角卡片、柔和阴影、Logo 橙色主操作。
- 首版仅浅色主题，不引入新的构建工具或组件库。

## Requirements

- 建立统一 CSS Variables 和 Element Plus 主题覆盖。
- 重构管理员 PC 布局为可折叠侧栏 + 顶部工具栏。
- 重构员工 PC 布局为简洁顶部导航。
- 建立手机底部标签导航，管理员端全部核心功能可用。
- 统一登录、用户管理、供应商、菜单管理、个人中心及后续点餐页面视觉。
- PC 数据列表保留表格，手机转换信息卡片；复用同一 API 和权限逻辑。
- 复杂手机操作使用抽屉、全屏弹层或分步表单。
- 保持 Vue 3 + Element Plus 免构建架构。

## Acceptance Criteria

- [ ] Logo 在登录、PC 导航和手机端按设计规则正确展示且不变形。
- [ ] 全站颜色、字体、间距、圆角、阴影、按钮和状态色来自统一设计变量。
- [ ] 管理员 PC、员工 PC、管理员手机、员工手机导航均符合父任务设计。
- [ ] 登录、用户管理、供应商、菜单管理、个人中心完成响应式改造。
- [ ] 手机端可以完成管理员全部核心操作，不依赖横向滚动表格。
- [ ] 390px、768px、1440px 三类视口下无溢出、遮挡和不可点击操作。
- [ ] 现有 API、权限、菜单发布及用户管理行为不回归。

## Out of Scope

- 暗色模式。
- 引入 Node、Vite、Tailwind 或其他组件库。
- 修改后端业务规则和数据库契约。

## Open Questions

- 无。实施前由用户审阅归档的五类关键页面效果图并批准启动。

## Notes

- Keep `prd.md` focused on requirements, constraints, and acceptance criteria.
- Lightweight tasks can remain PRD-only.
- For complex tasks, add `design.md` for technical design and `implement.md` for execution planning before `task.py start`.
