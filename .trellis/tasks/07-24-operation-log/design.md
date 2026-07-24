# 操作日志 — 技术设计

## 架构与边界

新增独立模块 + 一条新迁移,不改既有业务模块行为:

新增文件:

- `migrations/M260724000001CreateOaOperationLogsTable.php` — 建表(中文注释)。
- `src/OperationLog/OperationLog.php` — 常量与映射:`ROUTE_ACTIONS`(路由名→中文动作)、`ROUTE_MODULES`(路由名前缀→模块枚举)、`MODULES`(模块枚举→中文名)、result 常量、敏感键清单。
- `src/OperationLog/LogRecorder.php` — 写入器:`record(array $row): void`,内部 try-catch,失败仅 runtime error log,绝不抛出。
- `src/OperationLog/LogFilter.php` — 查询筛选值对象(dateFrom/dateTo 默认最近 7 天、keyword、module、result、page/pageSize),`fromQuery()` 校验。
- `src/OperationLog/LogRepository.php` — 分页查询(手写参数化 SQL,模式同 `OrderRepository::list`:count + 页数据)。
- `src/OperationLog/LogService.php` — 查询编排,输出结构化行(action/module 中文、result 名称)。
- `src/Web/Shared/Middleware/OperationLogMiddleware.php` — 核心记录中间件(与 Auth/Admin 同目录,复用 Web\Shared 惯例)。
- `src/Web/OperationLog/ListAction.php` — `GET /api/operation-logs`。
- `src/Web/Page/LogsPageAction.php` — 页面壳。
- `public/static/app/logs.js` — 查询页面。

增量修改:

- `config/common/routes.php` — `/api` 组:在 `ApiExceptionMiddleware` 之后追加组级 `OperationLogMiddleware`;新增 `GET /api/operation-logs`(AdminMiddleware)与页面 `GET /logs`(`page.logs`)。
- `src/Web/Page/PageRenderer.php` — urls 增 `logs` 键。
- `public/static/app/common.js` — 侧栏「点餐汇总」后加「操作日志」;手机「更多管理」抽屉加入口;PAGE_META 加 `logs`;mobile-tabbar「更多」高亮条件追加 `logs`。
- `public/static/app/app.css` — logs 页增量样式(优先复用 orders/summary 的筛选卡与表格类)。

## 数据表

```sql
CREATE TABLE {{%oa_operation_logs}} (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT NULL COMMENT '操作人ID(登录失败/匿名为空)',
    `username` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '操作人用户名/登录尝试名快照',
    `real_name` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '操作人姓名快照',
    `module` VARCHAR(20) NOT NULL COMMENT '模块:auth/profile/users/suppliers/menus/orders/other',
    `route` VARCHAR(80) NOT NULL COMMENT '路由名',
    `action` VARCHAR(60) NOT NULL COMMENT '中文动作名快照',
    `method` VARCHAR(8) NOT NULL COMMENT 'HTTP方法',
    `target` VARCHAR(160) NOT NULL DEFAULT '' COMMENT '目标摘要(路由参数)',
    `params` JSON NULL COMMENT '请求参数摘要(脱敏后)',
    `result` SMALLINT NOT NULL COMMENT '结果:1成功 0失败',
    `code` INT NOT NULL COMMENT '业务码(成功200/失败业务码/500)',
    `message` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '失败消息(成功为空)',
    `ip` VARCHAR(45) NOT NULL DEFAULT '' COMMENT '客户端IP',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '记录时间',
    PRIMARY KEY (`id`),
    KEY `idx_operation_log_created` (`created_at`),
    KEY `idx_operation_log_user` (`user_id`, `created_at`),
    KEY `idx_operation_log_module` (`module`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='操作日志(审计流水)'
```

- 无外键(日志表独立,用户删除不影响历史;姓名/用户名已快照)。
- `username`/`real_name` 快照:操作人后来改名/删除,历史仍可读;页面显示优先 real_name。

## 中间件设计(核心)

挂载:`Group::create('/api')->middleware(ApiExceptionMiddleware::class)->middleware(OperationLogMiddleware::class)`。yiisoft middleware 先声明者先执行(外层),故 ApiException 在外、日志在内——实现后用「故意抛业务异常」冒烟验证顺序(失败记录存在 且 响应仍为统一 JSON)。

```
process(request, handler):
  method ∈ {GET, HEAD, OPTIONS} → 直接放行,不记录
  preUser = authService.currentUser()(try-catch,异常按 null)
  读 body 摘要:与 RequestInput 同款 (string)$request->getBody() + json_decode;脱敏 SENSITIVE_KEYS(password/new_password/old_password/password_confirm);值超 200 字符截断;整体 JSON 超 2000 字符丢弃为 {"_truncated":true}
  try:
    response = handler->handle(request)
    postUser = preUser ?? authService.currentUser()   // login 成功后补取
    record(result=1, code=response.statusCode==200?200:statusCode, user=postUser)
    return response
  catch AppException e:
    record(result=0, code=e.businessCode(), message=e.getMessage(), user=preUser)
    throw e                                            // 由外层 ApiExceptionMiddleware 转 JSON
  catch Throwable e:
    record(result=0, code=500, message='服务器内部错误', user=preUser)
    throw e
```

- 操作人:`preUser` 于 handle 前取(logout 场景关键——handle 后会话已清);login 成功用 `postUser` 补;login 失败 user_id=null、username 取 body 的 username 值(它不在敏感键内,保留)。
- 路由名:注入 `CurrentRoute`,`getName()`;组级中间件在路由匹配后执行,name 可用(实现时断言验证)。未匹配名兜底 `method + path`。
- target:`CurrentRoute::getArguments()` 按 `key=value` 逗号拼接(如 `date=2026-07-24, mealType=2`;users 路由 `id=5`)。
- 动作名:`OperationLog::ROUTE_ACTIONS[$routeName] ?? $routeName`;模块:`ROUTE_MODULES` 按路由名精确映射,未知归 `other`。
- IP:`serverParams['REMOTE_ADDR']`,若有 `X-Forwarded-For` 取第一个(VM nginx 直连场景 REMOTE_ADDR 即真实)。
- `LogRecorder::record` 全程 try-catch:写库异常仅 `logger->error`,不影响业务响应(AC6)。
- 性能:同步单条 INSERT,写操作 QPS 极低,无需队列/批量。

## 路由动作映射(全 26 条写端点)

auth:login 登录 / logout 登出;profile:password 修改个人密码;users:create 创建用户 / update 更新用户 / status 启停用户 / password 重置密码 / admin 设置管理员;suppliers:save 新建供应商 / update 更新供应商 / status 启停供应商;menus:save 保存菜单草稿 / publish 发布菜单 / emergency-publish 紧急发布 / withdraw 撤回菜单 / emergency-cancel 紧急取消 / delete 删除菜单 / copy 复制菜单 / copy-week 复制整周 / meal-days.publish 按天发布 / no-service 设为停餐 / serving 恢复供餐;orders:save 保存点餐 / cancel 取消点餐。

映射表与 routes.php 的对账进 check 清单:新增写路由若漏配映射,记录仍产生(路由名原文兜底),页面动作列显示路由名,可后补。

## API 契约

`GET /api/operation-logs`(AdminMiddleware):

- 参数:`date_from`、`date_to`(默认今天-6 ~ 今天)、`keyword`(姓名/用户名 LIKE)、`module`(枚举,空=全部)、`result`(''/1/0)、`page`、`page_size`(默认 20,上限 100)。
- data:`{items: [{id, created_at, user_id, user_name(优先real_name), module, module_name, action, target, result, result_name, code, message, ip, params}], total, page, page_size, module_options: [{value,label}]}`。
- 日期范围上限 92 天(审计翻查需要比汇总宽);校验规则同 SummaryFilter 模式。

## 前端(logs.js)

- 结构参照 summary.js/orders.js:筛选卡(日期范围默认近 7 天、模块 el-select、结果 el-select、关键字 el-input、查询/重置)+ el-table + el-pagination。
- 结果列:成功=success tag、失败=danger tag(disable-transitions);失败行展示 message。
- 参数详情:表格行展开(el-table type="expand")内显示格式化 JSON(`<pre>`)与失败消息,避免弹窗在手机端的可用性问题。
- 移动端:≤767px 表格转卡片(复用既有 desktop-table/mobile-cards 投影机制)。
- 模块下拉选项由接口 `module_options` 返回(与后端枚举单源)。

## 兼容 / 回滚 / 风险

- 新迁移仅建新表;既有文件 4 处增量。回滚 = revert commit + `php yii migrate:down`(仅删日志表)。
- 中间件是唯一横切改动:异常路径必须重抛(吞异常会破坏统一 JSON 契约);AC6 用真实点餐请求防 body 流回归。
- 时区:created_at 由 MySQL CURRENT_TIMESTAMP(连接时区跟随项目现有约定);筛选按日期字符串比较 `created_at >= from 00:00:00 AND <= to 23:59:59`。
