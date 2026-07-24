# 目录结构与分层约定（Directory Structure）

> 用户管理模块确立的骨架，后续模块（菜单/点餐/汇总/日志）沿用。

## 分层

Yii3 官方结构 + CLAUDE.md 约定（Action 只做请求校验与调用 Service，不直接操作数据库）。

```
src/
├── Shared/                          # 跨模块共享，无业务
│   ├── Http/
│   │   ├── ApiResponse.php          # 统一 JSON：ApiResponse::success()/error() → {code,message,data}
│   │   ├── ApiExceptionMiddleware.php  # 挂 /api 分组最外层：AppException→JSON，未知异常→500+日志
│   │   ├── RequestInput.php         # 读取 JSON body / query，requiredString 缺失即抛 ValidationException
│   │   └── Body.php                 # 从字符串建 PSR-7 流（注意 HttpSoft Stream 无 create() 静态方法）
│   └── Exception/                   # 异常层级
│       ├── AppException.php         # 抽象基类，带 businessCode()
│       ├── BusinessException.php    # 业务规则冲突（默认 400）
│       ├── ValidationException.php  # 参数校验（400，带 errors 字段）
│       ├── AuthException.php        # 未登录（401）
│       ├── ForbiddenException.php   # 无权限（403）
│       └── NotFoundException.php    # 资源不存在（404）
├── <Domain>/                        # 领域层（如 User/），不依赖 Web
│   ├── <Entity>.php                 # 实体 + 常量映射（如 User::BRANCH / User::STATUS）
│   ├── <Entity>Repository.php       # 数据访问，yiisoft/db 查询构建器
│   ├── <Entity>Filter.php           # 列表查询条件（可空值区分"不筛选"vs"筛值含0"）
│   └── <X>Service.php               # 业务规则（唯一性、默认值、密码等）
└── Web/
    ├── <Feature>/<Verb>Action.php   # 单一 __invoke Action，final readonly
    ├── Page/                        # 页面壳（渲染 Vue 挂载点）+ PageRenderer
    └── Shared/
        ├── CurrentUser.php          # 从请求属性取当前 User（中间件注入）
        └── Middleware/
            ├── AuthMiddleware.php   # 要求登录，注入 CurrentUser::ATTRIBUTE
            └── AdminMiddleware.php  # 要求管理员（自包含含登录校验）
```

## 约定

- Action 一律 `final readonly class`，单一 `__invoke(ServerRequestInterface $request): ResponseInterface`。
- 路由集中在 `config/common/routes.php`，`/api` 用 `Group::create('/api')->middleware(ApiExceptionMiddleware::class)`，受保护路由挂 `AuthMiddleware`/`AdminMiddleware`。
- 路径参数用 `{id:\d+}`，Action 内注入 `Yiisoft\Router\CurrentRoute` 后 `$this->currentRoute->getArgument('id')`。
- 新增独立 DI 配置文件放 `config/common/di/*.php`（config-plugin 自动合并，改后 `composer yii-config-rebuild`）。
- 时区在 `src/bootstrap.php` 统一 `date_default_timezone_set('Asia/Shanghai')`。
- 前端不拆分：Yii3 输出页面壳，Vue 3 + Element Plus 免构建，静态资源本地化于 `public/static/vendor/`，页面 JS 在 `public/static/app/`。
