# 43W OA 点餐系统

公司内部点餐（报餐）系统：管理员维护供应商与每周菜单并发布，员工在截止时间前完成点餐，管理员按天/餐次汇总并导出报表，全部写操作留有操作日志。

后端基于 PHP + Yii3，前后端不分离：页面路由返回 HTML 壳，数据通过 `/api` 接口以 JSON 交互。前端页面兼容 PC 与手机，按分辨率自适应。

## 功能模块

| 模块 | 说明 | 页面 | 权限 |
| --- | --- | --- | --- |
| 用户管理 | 员工账号的创建、编辑、启用/停用、重置密码、设置管理员 | `/users` | 管理员 |
| 菜单管理 | 供应商维护；按周编辑菜单，支持发布/撤回/紧急发布/紧急取消/停餐/复制周菜单 | `/menus`、`/suppliers` | 管理员 |
| 点餐管理 | 员工按天与餐次点餐、改单、取消；查看全员点餐记录与改单历史 | `/ordering`、`/orders` | 登录员工 |
| 点餐汇总 | 按菜品/按人员/明细/未报名单四个视角汇总，支持导出 CSV | `/summary` | 管理员 |
| 操作日志 | 记录所有写操作（及白名单内的 GET，如导出 CSV），可按条件查询 | `/logs` | 管理员 |

另有登录页 `/login` 和个人资料页 `/profile`（查看资料、修改密码）。

## 技术栈

- **后端**：PHP 8.3、Yii3（yiisoft/app 模板，路由 + Action 单类模式）
- **数据库**：MySQL（yiisoft/db-mysql，迁移由 yiisoft/db-migration 管理）
- **测试**：Codeception（含 PhpBrowser 验收测试）
- **质量工具**：PHP CS Fixer（PSR-12）、Psalm、Rector、composer-dependency-analyser

## 目录结构

```
├── config/          # Yii3 配置（路由、DI、参数；敏感配置禁止改动）
├── migrations/      # 数据库迁移（仅可新增，字段需中文注释）
├── public/          # Web 入口与静态资源
├── src/
│   ├── User/            # 用户领域：认证、用户 CRUD、会话策略
│   ├── MealMenu/        # 菜单领域：供应商、周菜单、发布/截止策略
│   ├── MealOrder/       # 点餐领域：下单校验、订单状态、改单记录
│   ├── MealSummary/     # 汇总领域：多视角统计与导出
│   ├── OperationLog/    # 操作日志领域：记录与查询
│   ├── Shared/          # 通用异常层级、ApiResponse、请求输入等
│   ├── Web/             # HTTP 层：按模块分组的 Action、中间件、页面渲染
│   └── Console/         # 控制台命令
├── tests/           # Codeception 测试
├── docker/          # Docker 开发/测试/生产编排（配合 Makefile）
└── docs/mockups/    # 页面设计稿
```

## 快速开始

要求：PHP 8.2 – 8.5、Composer、MySQL。

```bash
# 1. 安装依赖
composer install

# 2. 配置环境变量（数据库连接等）
cp .env.example .env

# 3. 建库后执行迁移
./yii migrate:up

# 4. 启动开发服务
./yii serve --port=8080
```

访问 `http://localhost:8080` 即可（首页即登录页）。

## 常用命令

```bash
./yii serve --port=8080        # 启动开发服务
./yii migrate:up               # 应用迁移
./yii migrate:new              # 查看未应用的迁移
./yii migrate:create <Name>    # 创建迁移

vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff   # 修复代码规范（每次改完代码必跑）
vendor/bin/codecept run        # 运行测试（或 composer test）
vendor/bin/psalm               # 静态分析
```

Docker 方式（可选，命令封装在 Makefile 中）：

```bash
make up        # 启动开发环境
make shell     # 进入容器
make test      # 在测试环境跑 Codeception
make cs-fix    # PHP CS Fixer
make help      # 查看全部目标
```

## 接口约定

- 所有接口挂在 `/api` 前缀下，统一返回 JSON：

```json
// 成功
{ "code": 200, "message": "成功消息", "data": { } }
// 失败
{ "code": 500, "message": "失败消息", "data": { } }
```

- 认证基于 Session：`AuthMiddleware` 要求登录，`AdminMiddleware` 要求管理员。
- `/api` 分组统一挂载异常转 JSON 中间件与操作日志中间件；异常按业务/逻辑/错误分层（见 `src/Shared/Exception/`），统一捕获并记录日志。
- 时区统一为 `Asia/Shanghai`，日期时间字段存储使用 UTC 或 timestamp。

## 开发约定

- 遵循 PSR-12 与 Yii3 官方结构；控制器（Action）只做请求验证与调用 Service，不直接操作数据库。
- `config/` 下的数据库等敏感配置、已存在的迁移文件、`.env` 密钥文件禁止修改。
- 更多协作约定见 `CLAUDE.md` 与 `.trellis/spec/`。
