# 项目介绍

这是一个点餐系统。

主要功能：
- 用户管理
- 菜单管理
- 点餐管理
- 点餐汇总
- 操作日志


## 技术栈

Backend:
- PHP 8.3
- Yii3

Database:
- MySQL


## 基本原则

- 无论我使用什么语言，请始终使用「简体中文」回答我的问题, 包括 Todo 和思考内容。
- 输出代码前，**可联网搜索最佳实践（Best Practices）**，但需遵守以下来源规则：
  - ✅ 优先使用官方文档、GitHub、learnku 社区、Workerman 官方社区、Stack Overflow、Medium、Dev.to、Hacker News、Laravel News 等。
  - ❎ 禁止引用内容农场：如 csdn.net、阿里云/腾讯云/华为云社区等低质量来源。

## 开发原则

- 遵循 PSR-12 规范，Yii3 官方结构。
- 所有返回结果统一为 JSON：
```json
// 成功
{ "code": 200, "message": "成功消息", "data": { ... } }
// 失败
{ "code": 500, "message": "失败消息", "data": { ... } }
```
- 控制器中仅处理请求验证与调用 Service；不直接操作数据库。
- 异常必须统一捕获并记录日志，异常类层级区分业务异常、逻辑异常、错误异常等。
- 统一时区为 Asia/Shanghai，日期时间字段使用 UTC 或 timestamp。
- 每次代码编写完毕请执行预定的命令：
```bash
# 修复代码规范
vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff
```
- 避免在 工具文件（如 `helpers.php`）中混入业务代码。
- 前端页面兼容PC、手机多设备，根据分辨率自适应。
- 数据库迁移需要中文注释字段。

## 🚫 禁止修改的部分
- `config/` 目录下的数据库、Redis 连接等敏感配置。
- 已存在的迁移文件（仅可新增）。
- `.env` 或其他包含密钥的文件。
- 日志路径、生产环境相关配置。

## 重要命令

- 启动服务：
```bash
./yii serve --port=8080
```

- 修复代码规范：
```bash
vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff
```
