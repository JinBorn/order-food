# 用户点餐模块 — 执行计划

## 阶段 A：菜单发布契约与订单常量

- [x] A1. publication 菜品快照补充稳定 `item_id`，保持旧字段兼容。
- [x] A2. 定义订单状态、修订动作、有效统计状态和餐次常量映射。
- [x] A3. 实现 `OrderSelectionValidator`，覆盖四类规则、重复项、错类别、少选和多选。

## 阶段 B：数据库与 Repository

- [x] B1. 新增迁移创建 `oa_meal_orders`、`oa_meal_order_items`、`oa_meal_order_revisions`。
- [x] B2. 建立用户/日期/餐次唯一索引、筛选索引和必要外键。
- [x] B3. 实现订单读取、分页筛选、乐观锁更新、当前 items 替换和 revision 追加。
- [x] B4. 实现 publication 读取器，按快照校验当前有效版本与绝对截止时间。

## 阶段 C：订单业务服务

- [x] C1. 实现首次提交、修改、取消后重订、菜单更新后重新确认。
- [x] C2. 实现截止前取消；截止后所有普通写操作拒绝。
- [x] C3. 事务内保存主订单、当前 items 和不可变 revision。
- [x] C4. 使用 `expected_revision` 和唯一索引处理并发、双击和重复提交。
- [x] C5. 实现全员记录分页筛选与修订详情，人员信息关联当前用户资料。

## 阶段 D：菜单生命周期联动

- [x] D1. 实现 `OrderMenuImpactService` 批量更新受影响订单并写 revision。
- [x] D2. 截止前撤回/重新发布 → `NEEDS_RECONFIRMATION`。
- [x] D3. 紧急取消 → `CANCELLED_BY_MENU`。
- [x] D4. 截止后紧急换版 → `NEEDS_ADMIN_ATTENTION`。
- [x] D5. 菜单 publication 与订单影响更新放入同一事务并验证回滚。

## 阶段 E：API 与页面路由

- [x] E1. 新增三周 overview、保存、取消、全员列表、修订详情 API。
- [x] E2. 全部接口挂 `AuthMiddleware`；个人写接口在 Service 校验订单归属。
- [x] E3. 新增 `/ordering` 与 `/orders` 页面 Action 和 `PageRenderer` URL。
- [x] E4. 更新公共导航：员工 PC/手机增加“点餐”“点餐记录”，管理员也可进入全员记录。

## 阶段 F：员工三周点餐页

- [x] F1. 实现本周、下周、下下周稀疏周视图，仅投影有 publication 或关联订单状态的日期餐次。
- [x] F2. 单供应商自动选中；多供应商显式选择；切换时清空菜品。
- [x] F3. 实现四类选菜交互、实时配额反馈和单餐独立确认。
- [x] F4. 实现修改、取消、取消后重订、菜单更新后重新确认。
- [x] F5. PC 与手机响应式布局，手机底部确认按钮不遮挡导航和内容。
- [x] F6. 验证仅工作日午餐发布时只显示 5 张午餐卡，不出现空早餐、晚餐和周末占位。

## 阶段 G：全员点餐记录页

- [x] G1. 实现默认全部历史、全部状态、50 条分页表格。
- [x] G2. 实现人员、部门、日期、餐次、供应商、状态筛选。
- [x] G3. 显示姓名优先/用户名回退、当前部门、供应商、菜品和明确状态。
- [x] G4. 实现修订历史详情抽屉；所有员工只读他人订单。
- [x] G5. 手机端转换为记录卡片，不使用横向滚动表格作为主交互。

## 阶段 H：测试与质量验证

- [x] H1. Unit：四类精确选菜、重复/错类别、截止边界、状态机。
- [x] H2. Unit/Service：首次提交、修改、取消、重订、重新确认、乐观锁冲突。
- [x] H3. Integration：事务回滚、唯一约束、菜单重新发布/撤回/紧急取消联动。
- [x] H4. Functional/API：未登录 401、本人写权限、全员读权限、他人写拒绝、分页筛选。
- [x] H5. JS `node --check`；390/768/1440 三视口手动检查。
- [x] H6. 真实 MySQL 事务烟测：发布菜单→下单→修改→取消→重订→换版失效→重新确认。
- [x] H7. PHP CS Fixer、Psalm、Unit、Functional、Console 全部通过。

## 验证命令

```bash
composer validate
php yii migrate:up --force-yes
php vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff
php vendor/bin/psalm --no-cache --no-progress
php vendor/bin/codecept run Unit,Functional,Console --no-colors
node --check public/static/app/ordering.js
node --check public/static/app/orders.js
```

所有 PHP、迁移和数据库验证在 Vagrant VM `/www/43w-oa-v2` 中运行。

## 高风险点与回滚

| 风险 | 缓解与回滚 |
|---|---|
| 菜单换版后旧订单仍被当作有效 | 菜单与订单影响同事务；集成测试验证状态批量更新 |
| 双击产生重复订单 | 唯一索引 + `expected_revision` 乐观锁 |
| 前端规则校验与服务端不一致 | 服务端从 publication 恢复统一规则；前端只做提示 |
| 历史菜品因菜单编辑漂移 | order items + revision 保存 publication 选择快照 |
| 全员可见导致越权写 | 全员列表独立只读接口；所有写操作校验 `user_id` |
| 公共导航与并行 UI 任务冲突 | 开发前重新读取当前 `common.js/app.css`，只做增量合并 |

## 启动门槛

- [x] 产品规则已逐项访谈并写入 PRD。
- [x] 数据模型、状态机、API、菜单联动和页面边界已设计。
- [x] 实施顺序、验证命令和回滚点已记录。
- [x] 用户审阅 PRD、设计与执行计划并批准开始实施。
