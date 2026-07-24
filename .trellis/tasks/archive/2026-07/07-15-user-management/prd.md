# 用户管理模块

## Goal

为点餐系统搭建用户管理模块（首个业务模块），支撑后续菜单管理、点餐管理、点餐汇总、操作日志等功能对"用户身份"的依赖。复用旧系统 `oa_users` 表，不重新导入用户。

## 已确认事实（代码库探索结论）

- 项目为全新 Yii3 应用模板（yiisoft/app），`src/` 下仅有脚手架代码（HomePage、NotFound、HelloCommand）。
- **没有数据库访问层**：composer.json 中无 `yiisoft/db` / `yiisoft/db-mysql` / Cycle ORM 等包；无迁移文件、无迁移工具。
- **没有认证/授权包**：无 `yiisoft/auth`、`yiisoft/user`、`yiisoft/rbac`。
- 已有 `yiisoft/session`、`yiisoft/csrf`（模板自带）。
- 路由仅有 `/` 首页；无 API 分组。
- CLAUDE.md 约定：PHP 8.3 + Yii3 + MySQL；统一 JSON 返回格式（code/message/data）；控制器只做验证与调用 Service；时区 Asia/Shanghai，时间字段用 UTC 或 timestamp；PSR-12 + php-cs-fixer；前端页面兼容 PC/手机多设备自适应。
- 结论：用户管理是**从零搭建**的复杂任务，需连带引入数据库层与迁移工具。

## 已确认事实与决策（用户确认）

- 已存在一个旧点餐系统（推测为 Yii2，依据 `auth_key`/`access_token` 字段风格），用户数据在 `oa_users` 表，约 326 个用户。
- **要求复用 `oa_users` 表，不重新导入用户。**
- `oa_users` 表结构关键点：
  - `username` varchar(255) 唯一键；`real_name` 姓名；`branch` smallint（部门码）；`status` smallint（状态码）。
  - `password` varchar(32) —— MD5 哈希。
  - `auth_key` varchar(32) —— 旧系统密码盐，新系统必须继续用于 `md5(auth_key . password)`；`access_token` varchar(32) 为遗留字段，新系统不使用。
  - `created_at`/`updated_at` 为 MySQL timestamp，DEFAULT CURRENT_TIMESTAMP。
  - 无 role/角色字段。
- **数据库策略：同库接管，可改表。** 新系统直接接管旧系统数据库，旧系统将下线；允许对 `oa_users` 新增字段等结构变更（仅新增迁移，不重建已有表）。
- **角色模型：不引入 RBAC，用 `branch`（部门）+ 管理员标记判断。** 部门映射：
  ```php
  const BRANCH = [
      1 => '技术',
      2 => '行政人事财务',
      3 => '市场',
      4 => '美术',
      5 => '客服',
      6 => '运营',
      8 => '直播',
  ];
  ```
  管理权限归属：**技术部门（branch=1）整体拥有管理权限；同时支持按用户单独指定管理员**（`oa_users` 新增 `is_admin` 字段）。权限判断：`branch == 1 || is_admin == 1`。
- **status 字段语义（用户确认）：**
  ```php
  const STATUS = [
      0 => '禁用',
      1 => '启用',
  ];
  ```
  登录与受保护接口校验 `status == 1`；注意旧表默认值为 0（禁用）,创建用户时必须显式写入 `status = 1`。
- **认证方式：Session 登录。** 用户名+密码登录，服务端 Session 保持登录态（复用 `yiisoft/session` + `yiisoft/csrf`）。
- **密码策略：保持旧系统盐化 MD5 不变。** 登录验证与存储使用 `md5(auth_key . password)`，不升级哈希算法、不改 `password` 字段；创建用户时生成新的 `auth_key`，重置/修改密码沿用该用户原盐。
- **数据库访问层：`yiisoft/db` + `yiisoft/db-mysql` 查询构建器 + `yiisoft/db-migration` 迁移工具**，配合手写 Repository；后续所有模块沿用。
- **前端方案：不拆分前后端。** Yii3 服务端输出页面壳，Vue 3 + Element Plus 免构建（CDN 或本地静态资源）；接口统一 JSON 供页面 AJAX 调用；页面需精美并兼容 PC/手机自适应。

## Requirements

### 基础设施（本任务连带搭建）
1. 引入 `yiisoft/db` + `yiisoft/db-mysql` + `yiisoft/db-migration`，配置 MySQL 连接（凭据走 `.env`/环境变量，由用户自行填写，不提交密钥）。
2. 新增迁移：`oa_users` 增加 `is_admin` 字段（smallint，默认 0）；不重建、不修改已有表结构其余部分。

### 认证
3. 登录接口：用户名 + 密码（MD5 校验），成功后写入 Session；返回统一 JSON。
4. 登出接口：销毁 Session。
5. 认证中间件：未登录访问受保护接口返回统一 JSON 错误；被禁用（status 非正常值）的用户不能登录、已登录的禁用用户后续请求拒绝。
6. 权限判断：管理员 = `branch == 1（技术）` 或 `is_admin == 1`；非管理员访问管理接口返回统一 JSON 错误。

### 管理员功能（JSON 接口 + 页面）
7. 用户列表：分页查询，支持按部门（branch）、状态（status）、关键字（username/real_name 模糊）筛选。
8. 创建用户：用户名（唯一校验）、姓名、部门、初始密码。
9. 编辑用户：姓名、部门。
10. 启用/禁用用户（改 status，不做物理删除）。
11. 重置用户密码。
12. 设置/取消用户的管理员标记（is_admin）。

### 员工自助（JSON 接口 + 页面）
13. 查看个人信息（用户名、姓名、部门、是否管理员）。
14. 修改自己的密码（需验证旧密码）。

### 前端页面
15. 登录页：用户名+密码表单，错误提示；PC/手机自适应。
16. 用户管理页（仅管理员可见）：列表（筛选、分页）+ 创建/编辑/禁用/重置密码/设管理员操作；PC/手机自适应。
17. 个人中心页：查看个人信息、修改密码；PC/手机自适应。
18. 页面由 Yii3 渲染壳，Vue 3 + Element Plus 免构建实现交互，静态资源本地化或 CDN 引入，无 Node 构建步骤。

## Acceptance Criteria

- [ ] `composer.json` 引入 yiisoft/db、yiisoft/db-mysql、yiisoft/db-migration；`./yii` 可执行迁移命令。
- [ ] 迁移执行后 `oa_users` 表新增 `is_admin smallint NOT NULL DEFAULT 0`，原有数据与字段不受影响。
- [ ] 使用旧表中已有用户的用户名+原密码可以登录成功；密码错误/用户禁用时登录失败并返回统一 JSON 错误。
- [ ] 登录后 Session 保持登录态；登出后受保护接口返回未登录错误。
- [ ] `branch=1` 的用户与 `is_admin=1` 的用户可以访问全部管理接口；其他用户访问管理接口被拒绝（统一 JSON 错误）。
- [ ] 用户列表支持分页与部门/状态/关键字筛选，返回数据正确。
- [ ] 创建用户：重复用户名被拒绝；创建成功后新用户可用初始密码登录。
- [ ] 编辑、启用/禁用、重置密码、设置管理员标记各接口行为正确；被禁用用户无法登录。
- [ ] 员工可查看个人信息；修改密码需旧密码验证，改完后新密码可登录、旧密码失效。
- [ ] 所有接口返回统一 JSON 格式 `{code, message, data}`；异常被统一捕获并记录日志。
- [ ] 登录页、用户管理页、个人中心页在 PC 与手机分辨率下均可正常使用（自适应布局）。
- [ ] `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff` 通过，无待修复项。

## Out of Scope

- 自助注册（账号由管理员创建）。
- 物理删除用户（仅启用/禁用）。
- RBAC/独立角色体系（用 branch + is_admin 判断）。
- 密码哈希升级（保持 MD5）。
- `auth_key`/`access_token` 相关的 Token 认证。
- 菜单管理、点餐管理、点餐汇总、操作日志等其他模块（后续任务）。

## Open Questions

- 无（关键问题已在访谈中收敛）。
