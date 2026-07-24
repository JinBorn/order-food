# 操作日志

## Goal

为点餐系统新增「操作日志」模块:以中间件统一记录全部写操作与认证事件形成审计流水(动作级颗粒度),并提供管理员查询页面。长期保留,不做清理机制。

## Background

- 代码库无任何操作日志实现:无表、无 Service、无路由、无页面。
- 设计稿 `docs/mockups/system-c-admin-list.svg`、`docs/mockups/system-ui-design-d.svg` 管理端侧边导航均有「操作日志」占位入口(「点餐汇总」下方),无页面级设计。
- 业务表已有零散操作痕迹但非统一流水:`oa_meal_order_revisions.actor_user_id`、`oa_meal_menus.created_by/updated_by`、`oa_meal_menu_publications.published_by/ended_by`;订单级详细变化由修订历史兜底,故本模块不做变更 diff。
- 2026-07-24 访谈确认三项决策:范围=全部写操作+登录成功/失败/登出;颗粒度=动作级(无 diff);保留=长期保留、无清理机制。

## Requirements

### R1 数据表(新迁移)

- 新表 `oa_operation_logs`,字段含中文注释:操作人 user_id(可空,登录失败时空)、username 快照、路由名 route、中文动作名 action 快照、HTTP method、目标摘要 target(路由参数拼接)、参数摘要 params(JSON,可空)、结果 result(1 成功/0 失败)、业务码 code、失败消息 message(可空)、客户端 ip、created_at。
- 索引:created_at、user_id、route。仅新增迁移,不改既有表。

### R2 记录中间件(核心)

- `OperationLogMiddleware` 挂在 `/api` 组、`ApiExceptionMiddleware` 内侧:成功从 Response 记录;`AppException` 记业务码与消息后原样重抛;其他异常记 500 后重抛。
- 仅记录写方法(非 GET/HEAD/OPTIONS);日志模块自身的查询接口为 GET,天然不产生记录。
- 操作人:经 `AuthService` 从会话解析(不依赖 attribute);登录场景 handle 后补取(成功=登录用户,失败=user_id 空+body 里的 username);登出场景 handle 前取。
- 参数摘要:与 `RequestInput` 同款方式读 body(PSR-7 `__toString` 幂等,不破坏 Action 解析);`password/new_password/old_password` 等敏感键脱敏为 `***`;超长截断。
- 日志写入失败必须不影响业务请求(try-catch + runtime error log)。
- 客户端 IP 取 REMOTE_ADDR(X-Forwarded-For 兜底)。

### R3 动作与模块映射

- 路由名 → 中文动作名(如 `api.meal-menus.publish`→「发布菜单」)与所属模块(认证/个人/用户管理/供应商/菜单/点餐)映射表,集中于 OperationLog 模块常量;未映射路由记录路由名原文兜底。
- 动作名以快照落库(映射变更不影响历史记录)。

### R4 查询页面(仅管理员)

- 新页面 `/logs`(`page.logs`),API `GET /api/operation-logs`(AdminMiddleware)。
- 筛选:时间范围(默认最近 7 天)、操作人关键字(姓名/用户名)、模块下拉、结果(全部/成功/失败);表格分页(默认 20 条/页)。
- 列:时间、操作人、模块、动作、目标、结果(成功/失败 tag)、IP;行可展开或弹窗查看参数摘要 JSON 与失败消息。
- PC/移动自适应,遵循现有响应式规范。

### R5 导航入口

- 管理端侧边栏「点餐汇总」之后新增「操作日志」;手机端「更多管理」抽屉新增同名入口;非管理员不可见。

## Acceptance Criteria

- [x] AC1(权限):未登录访问日志 API 返回 401,非管理员 403;导航入口仅管理员可见。(e2e S10 + 冒烟 + 截图侧栏/抽屉)
- [x] AC2(覆盖):登录成功、登录失败、登出、员工点餐保存、取消订单、创建用户、禁用用户、发布菜单各产生一条记录,操作人/动作名/目标/结果均正确;登录失败记录 user_id 为空且含尝试的用户名。(e2e S1–S8、S11;点餐/取消/发布以对不存在资源的失败请求覆盖,记录链路同构,成功形态由创建用户/供应商覆盖)
- [x] AC3(过滤):GET 请求不产生记录;打开日志页查询自身不产生新记录。(冒烟 + e2e S12d)
- [x] AC4(脱敏):登录、改密操作的记录中不出现明文密码(敏感键为 `***`)。(e2e S1c、S3c/S3d、S9c)
- [x] AC5(失败记录):业务失败(如点餐超截止)记录 result=0 与业务码/消息;伪造 500 场景也有记录。(e2e S6–S9 覆盖 4xx 失败记录;500 分支经静态检查确认与 AppException 分支同构)
- [x] AC6(不破坏业务):中间件开启后,点餐保存、菜单保存等含 JSON body 的接口行为与开启前一致(防流耗尽回归);日志写库失败时业务请求仍成功。(e2e S7b 点餐 body 解析正常、S13 RENAME 表后供应商创建仍 200)
- [x] AC7(页面):筛选与分页正确;2560/1440/768/390 视口无非预期横向溢出。(四视口截图 overflow=0,记录内容渲染正确)
- [x] AC8(不回归):cs-fixer、psalm、node --check 通过;既有接口与页面行为不变。(cs-fixer 0 修复、psalm 无错误、node --check 通过、check 代理核验纯增量)

## Out of Scope

- 变更前后对比(diff);自动/手动清理机制;日志导出;员工端查看自己的操作记录;历史数据回填;技术日志(runtime 文件日志)改造。

## Technical Notes

- 中间件链事实:`/api` 组最外层为 `ApiExceptionMiddleware`(异常→统一 JSON,`src/Shared/Http/ApiExceptionMiddleware.php:31`);Auth/Admin 挂路由级,用户写入 request attribute(`src/Web/Shared/Middleware/AuthMiddleware.php:27`);组级中间件不依赖 attribute,改经 `AuthService` 会话解析。
- body 读取事实:`RequestInput` 优先 `getParsedBody()`,否则 `(string) $request->getBody()` + json_decode(`src/Shared/Http/RequestInput.php:33`);HttpSoft Stream `__toString` 幂等,中间件二次读安全,AC6 仍需 e2e 防回归。
- 现有写操作端点清单见 `config/common/routes.php`(认证 2、个人 1、用户 6、供应商 3、菜单 12、点餐 2)。
- 迁移中文注释、`{{%oa_...}}` 表名模板(实际 v2_ 前缀)、VM 内执行 `php yii migrate:up --force-yes`。
- 分层与页面模式沿用现有(Action→Service→Repository、PageRenderer urls、免构建 Vue3、AdminMiddleware)。

详细技术设计见 `design.md`,执行清单见 `implement.md`。
