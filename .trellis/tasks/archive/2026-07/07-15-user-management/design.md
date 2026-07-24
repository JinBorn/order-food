# 用户管理模块 — 技术设计

## 1. 架构与边界

遵循模板现有结构（`src/Web/<Feature>/Action.php` 风格）+ CLAUDE.md 分层约定（控制器只做验证与调用 Service，不直接操作数据库）。

```
src/
├── Shared/
│   ├── Http/ApiResponse.php            # 统一 JSON 响应构造 {code, message, data}
│   └── Exception/
│       ├── BusinessException.php       # 业务异常（预期内，如"用户名已存在"）
│       ├── LogicException.php          # 逻辑异常（参数/状态不合法）
│       └── ...                         # 统一异常层级，供全局捕获记录日志
├── User/                               # 用户领域（不依赖 Web 层）
│   ├── User.php                        # 用户实体（含 BRANCH / STATUS 常量映射）
│   ├── UserRepository.php              # 基于 yiisoft/db 查询构建器的数据访问
│   ├── UserService.php                 # 管理员 CRUD / 重置密码 / 设管理员
│   └── AuthService.php                 # 登录校验（MD5）、Session 身份读写、权限判断
└── Web/
    ├── Auth/                           # POST /api/auth/login|logout, GET /api/auth/me
    ├── UserAdmin/                      # /api/users 管理接口（仅管理员）
    ├── Profile/                        # /api/profile 个人信息与改密码
    ├── Page/                           # 页面壳：/login, /users, /profile（渲染 Vue 挂载点）
    └── Shared/Middleware/
        ├── AuthMiddleware.php          # Session 未登录 / 用户被禁用 → 401 JSON
        └── AdminMiddleware.php         # 非管理员 → 403 JSON
```

## 2. 数据层

- 包：`yiisoft/db` + `yiisoft/db-mysql`（查询构建器）+ `yiisoft/db-migration`（迁移）。
- 连接配置：新增 `config/common/di/db.php`，DSN/账号/密码从环境变量读取（`DB_HOST`、`DB_PORT`、`DB_NAME`、`DB_USER`、`DB_PASSWORD`）。**不提交任何密钥**；`.env` 由用户自行填写（项目 dev 依赖已有 vlucas/phpdotenv）。
- 迁移（两条，按时间戳前缀排序执行）：
  1. `M260715000000CreateOaUsersTable`：建 `oa_users` **原始结构**（不含 is_admin，复刻旧系统 DDL：字符集/collation/注释/索引/`USING BTREE`/`ROW_FORMAT=DYNAMIC` 逐字一致）。**幂等**——`up` 先查表是否存在，存在则跳过建表（接管旧库场景安全，不碰真实数据）。
  2. `M260715000001AddIsAdminColumnToOaUsers`：`ALTER TABLE ... ADD COLUMN is_admin smallint NOT NULL DEFAULT 0 ... AFTER status`。
  - **两种安装路径都正确**：
    - 全新安装：建表(无is_admin) → 加 is_admin 列，最终结构与接管的旧库完全一致（已用临时空库 diff 验证 0 差异）。
    - 接管旧库：建表迁移检测到表已存在→跳过；is_admin 列迁移此前已应用。191 条真实数据不受影响（已验证）。
  - 只新增迁移、不修改既有迁移（CLAUDE.md 禁改）。
- 实体常量（与旧系统对齐，来源：用户确认）：
  ```php
  public const BRANCH = [1 => '技术', 2 => '行政人事财务', 3 => '市场', 4 => '美术', 5 => '客服', 6 => '运营', 8 => '直播'];
  public const STATUS = [0 => '禁用', 1 => '启用'];
  ```
- 时间：PHP 统一 `Asia/Shanghai`；`created_at`/`updated_at` 沿用 MySQL timestamp 默认值，更新时由 Repository 显式写 `updated_at`。

## 3. 认证与权限

- 登录：`AuthService::login(username, password)` → 查询用户 → `hash_equals($row['password'], md5($row['auth_key'] . $password))` → 校验 `status == 1` → Session 写入 `user_id`。
- 登录态：每次请求 AuthMiddleware 从 Session 取 `user_id`，查库获取当前用户（保证禁用即时生效），注入请求属性供后续使用。
- 权限：`AuthService::isAdmin(User $u): bool` = `$u->branch === 1 || $u->isAdmin === 1`；AdminMiddleware 复用。
- CSRF：页面表单/AJAX 携带 CSRF token（模板已有 yiisoft/csrf，页面壳注入 meta，前端请求带 header）。
- 密码存储：沿用旧系统 `md5(auth_key . password)`（用户决策；不做哈希升级）。
- Session 固定攻击防护：登录、登出和两小时空闲超时均轮换 SID；空闲超时后销毁旧 Session，打开新匿名 Session 再 `regenerateId()`，禁止重新设置为请求中的旧 SID。

## 4. 接口契约（统一 JSON：`{code, message, data}`；成功 200，业务失败 4xx/500 语义码）

| 方法 | 路径 | 权限 | 说明 |
|---|---|---|---|
| POST | /api/auth/login | 公开 | 登录，body: username/password |
| POST | /api/auth/logout | 登录 | 登出销毁 Session |
| GET | /api/auth/me | 登录 | 当前用户信息（含 is_admin 判定结果） |
| GET | /api/users | 管理员 | 列表：page/pageSize/branch/status/keyword |
| POST | /api/users | 管理员 | 创建：username/real_name/branch/password（status=1） |
| PUT | /api/users/{id} | 管理员 | 编辑：real_name/branch |
| PATCH | /api/users/{id}/status | 管理员 | 启用/禁用：status 0|1 |
| PATCH | /api/users/{id}/password | 管理员 | 重置密码 |
| PATCH | /api/users/{id}/admin | 管理员 | 设置/取消 is_admin |
| GET | /api/profile | 登录 | 个人信息 |
| PATCH | /api/profile/password | 登录 | 改密码：old_password/new_password |

页面路由：`GET /login`、`GET /users`（管理员）、`GET /profile`；`GET /` 登录后跳转占位首页。

错误码约定：200 成功；400 参数错误；401 未登录；403 无权限；404 不存在；500 服务器错误。message 为中文用户可读文案。

## 5. 前端方案（免构建）

- Yii3 视图渲染页面壳（复用现有 Layout 体系或新增精简 Layout），页面内 `<div id="app">` + 内联/独立 JS 文件挂载 Vue。
- Vue 3（`vue.global.prod.js`）+ Element Plus（js+css）+ @element-plus/icons，静态资源**本地化**存放于 `public/static/vendor/`（避免外网 CDN 依赖，内网可用）。
- 响应式：Element Plus 组件 + 自定义 media query；手机端表格降级为卡片列表、操作收进下拉，登录页单列布局。
- 所有数据交互走上表 JSON 接口，携带 CSRF header。

## 6. 异常与日志

- 全局异常处理：API 路径下异常统一转 JSON（BusinessException → 对应 code + 中文 message；未知异常 → 500 + 记录 error 日志，不泄露堆栈）。
- 使用模板自带 `yiisoft/log` 文件目标；不改动日志路径配置。

## 7. 兼容与运维

- `auth_key`/`access_token` 列保留不动；`auth_key` 参与密码哈希，`access_token` 不读写。
- 旧系统将下线，无双写/同步问题。
- 回滚：迁移支持 down（DROP COLUMN is_admin）；代码均为新增文件，回滚即删除；不触碰 `config/` 现有敏感配置与已存在迁移（本项目原本无迁移）。

## 8. 主要权衡记录

- 盐化 MD5 保持不变：用户明确决策，继续兼容旧数据的 `md5(auth_key . password)`，放弃透明升级方案；风险已知会。
- branch+is_admin 代替 RBAC：满足当前权限粒度，避免过度设计；若未来需要更细权限再演进。
- Element Plus 偏桌面：以自定义响应式布局弥补手机端体验；用户已知晓该权衡并选定此方案。
