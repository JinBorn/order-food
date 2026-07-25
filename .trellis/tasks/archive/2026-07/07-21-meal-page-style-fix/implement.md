# 执行计划：点餐页面样式修复

## 实施步骤

1. 在 `public/static/app/app.css` 的员工点餐区域补齐桌面基础规则：周视图、日期卡片、餐次行、编辑器、供应商选项、配额、菜品网格和操作区。
2. 为 `orders` 页面补充筛选网格、表格头、分页和移动卡片的页面级约束。
3. 复核 1199px、899px、767px、389px 媒体查询，消除与新增基础规则冲突的重复或失效覆盖。
4. 仅在 CSS 无法可靠解决时，小幅调整 `ordering.js` 或 `orders.js` 的结构类名，不改变行为逻辑。
5. 启动本地服务，使用已登录测试环境验证 2560px、1440px、768px、390px 两个页面。

## 验证

```powershell
node --check public/static/app/ordering.js
node --check public/static/app/orders.js
composer test
```

- 浏览器断言：`document.documentElement.scrollWidth === document.documentElement.clientWidth`。
- 截图检查：导航、标题、筛选区、周视图、编辑区、桌面表格、移动卡片、分页和固定确认条无重叠或裁切。
- 交互抽查：切换周、选择餐次、选择供应商/菜品、筛选记录、分页、打开历史抽屉。

## 高风险点

- `public/static/app/app.css` 是全站共享样式，新增规则必须使用页面级类限定作用域。
- Element Plus 日期范围控件和表格固定列会产生内部最小宽度，需要验证真实渲染而非只看 CSS。

## 回滚点

- 完成员工点餐基础样式后先独立验证，再加入点餐记录规则。
- 若任一步影响其他页面，回退对应页面级 CSS 区块并缩小选择器范围。
