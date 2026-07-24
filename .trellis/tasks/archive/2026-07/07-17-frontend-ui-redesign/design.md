# 前端 UI 统一改造 — 设计归档

本子任务以父任务设计为唯一视觉来源：

- [父任务设计规范](../07-17-system-ui-design/design.md)
- [品牌 Logo](../../../public/logo.png)

## 选定效果图

- [菜单工作台](../../../docs/mockups/menu-design-c.svg)
- [登录页](../../../docs/mockups/system-c-login.svg)
- [管理列表页](../../../docs/mockups/system-c-admin-list.svg)
- [个人中心](../../../docs/mockups/system-c-profile.svg)
- [员工点餐页](../../../docs/mockups/system-c-ordering.svg)

## 非选定参考

- `docs/mockups/system-ui-design-d.svg` 仅用于信息架构参考，不作为颜色和视觉风格来源。

## 实施边界

- 公共布局、主题变量和响应式组件优先于逐页样式。
- 桌面表格和手机卡片共享同一数据投影，不复制业务判断。
- 保持 Vue 3 + Element Plus 免构建模式。
- 改造必须可按页面回滚，不一次性删除全部旧样式。
