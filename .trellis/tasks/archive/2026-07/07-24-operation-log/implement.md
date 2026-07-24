# 操作日志 — 执行清单

前置:实现/检查子代理派发提示词首行必须是 `Active task: .trellis/tasks/07-24-operation-log`;上下文按 implement.jsonl → prd.md → design.md → implement.md 顺序加载。实现阶段不执行 git commit(Phase 3.4 主会话统一提交)。子代理无命令执行工具时,验证命令由主会话补跑(上一任务已验证此分工)。

## 一、后端

- [x] 1. 迁移 `migrations/M260724000001CreateOaOperationLogsTable.php`(表结构与中文注释严格按 design.md;幂等建表模式参照既有迁移)。
- [x] 2. `src/OperationLog/OperationLog.php`:ROUTE_ACTIONS(26 条写端点全量映射)、ROUTE_MODULES、MODULES、SENSITIVE_KEYS、result 常量。
- [x] 3. `src/OperationLog/LogRecorder.php`(写入器,内部 try-catch 永不抛出)+ `LogFilter.php`(fromQuery:默认近 7 天、上限 92 天、page_size≤100)+ `LogRepository.php`(count+分页查询)+ `LogService.php`(查询编排、module_options)。
- [x] 4. `src/Web/Shared/Middleware/OperationLogMiddleware.php`:按 design.md 伪代码实现(GET 放行、preUser/postUser、body 摘要脱敏截断、AppException/Throwable 记录后重抛、CurrentRoute 取路由名与参数)。
- [x] 5. `src/Web/OperationLog/ListAction.php` + `src/Web/Page/LogsPageAction.php`。
- [x] 6. `config/common/routes.php`:`/api` 组追加组级 OperationLogMiddleware(位于 ApiExceptionMiddleware 之后);`GET /api/operation-logs`(AdminMiddleware);页面 `GET /logs`。`PageRenderer.php` urls 加 `logs` 键。

## 二、前端

- [x] 7. `public/static/app/common.js`:PAGE_META 加 logs;侧栏「点餐汇总」后加「操作日志」按钮(icon 从 vendor bundle 现有集合选,如 Clock/Document);手机「更多管理」抽屉加入口;mobile-tabbar「更多」高亮条件追加 `active === 'logs'`。
- [x] 8. `public/static/app/logs.js`:筛选卡(近 7 天默认)+ el-table(行展开看 params JSON)+ 分页;结果 tag disable-transitions;移动端卡片投影。
- [x] 9. `public/static/app/app.css`:logs 增量样式(复用 summary/orders 既有类,新类前缀 `logs-`)。

## 三、验证(服务端命令均在 Vagrant VM 内;复杂命令写脚本文件跑,勿在命令行嵌套引号)

- [x] 10. 迁移:`php yii migrate:up --force-yes`;确认 `v2_oa_operation_logs` 建表与注释。
- [x] 11. `php vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff` + `php vendor/bin/psalm --no-cache --no-progress`。
- [x] 12. `node --check public/static/app/logs.js` 与 `common.js`(Windows 侧)。
- [x] 13. 中间件顺序冒烟:未登录 POST 任一写端点 → 401 JSON 且产生一条 result=0 记录;GET 端点不产生记录(AC3)。
- [x] 14. e2e 脚本(参照 07-23 模式:临时账号+真实 API,清理按 id):登录成功/失败、登出、点餐保存与取消(远未来日期造菜单)、创建/禁用用户、发布菜单 → 逐条核对 AC2 的记录字段;改密请求核对脱敏(AC4);业务失败(超截止点餐或重复用户名)核对 result=0 与业务码(AC5);对比中间件开启前后点餐保存行为一致(AC6,body 流回归)。
- [x] 15. 页面验证:管理员登录态筛选/分页/行展开;截图 2560/1440/768/390(iframe 驱动页模式,AC7)。
- [x] 16. 权限:非管理员 403、导航不可见(AC1)。

## 四、收尾(Phase 3)

- [x] 17. 3.3 spec:新增 `.trellis/spec/backend/operation-log-guidelines.md`(中间件契约、脱敏清单、映射对账规则、表约定),backend index 登记;新增写路由须同步映射表的规则写入 spec。
- [x] 18. 清理临时账号/驱动页/造数(按 id;`public/tmp-*.html` 他任务文件勿动)。
- [x] 19. 3.4 提交(单 commit:迁移+后端+前端+spec)。

## 风险与回滚点

- 中间件横切全部 API:异常必须原样重抛,写库失败必须吞掉(方向相反,勿写反);AC6 是最重要的回归项。
- 组级中间件里 CurrentRoute 的可用性是设计假设,第 13 步冒烟首先验证;不可用则降级为 `method+path` 记录并在 design.md 记录偏差。
- `{{%oa_...}}` 前缀、参数化 SQL 同前任务红线。
- 回滚:revert 单 commit + `php yii migrate:down`(仅删除日志表,无数据耦合)。
