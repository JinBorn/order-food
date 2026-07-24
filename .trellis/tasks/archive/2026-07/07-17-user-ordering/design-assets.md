# 用户点餐模块 — 设计资产归档

## 已选方案

- 方案 A：周卡片总览。
- 最终 SVG：[ordering-layout-a-selected-sparse.svg](../../../docs/mockups/ordering-layout-a-selected-sparse.svg)
- 最终 PNG 预览：[ordering-layout-a-selected-sparse.png](../../../docs/mockups/ordering-layout-a-selected-sparse.png)
- 初选方案原稿：[ordering-layout-a-week-board.svg](../../../docs/mockups/ordering-layout-a-week-board.svg)

## 用户确认的布局调整

- 周视图只展示已发布餐次，不固定渲染 7 天 × 早餐/午餐/晚餐空矩阵。
- 未发布或明确不供餐、且用户没有关联订单的餐次直接隐藏。
- 如果一周只提供周一至周五午餐，只显示 5 张日期卡，每张仅包含午餐。
- 已有订单后来进入取消、待重新确认、供餐取消或待管理员处理时，对应餐次仍展示状态。

## 保留的视觉规则

- 延续当前方案 C 的米白背景、白色圆角卡片、柔和阴影和品牌橙主操作。
- PC 先浏览整周，再在同页下方展开选中餐次。
- 手机单列日期卡，展开单餐内容，底部固定保存按钮与导航保持安全间距。
- 单供应商自动选中；多供应商必须主动选择，切换后清空菜品。

## 未选方案

- 方案 B：周矩阵看板，仅保留为信息密度参考。
- 方案 C：引导式单餐流程，仅保留为手机分步交互参考。
