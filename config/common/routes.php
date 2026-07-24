<?php

declare(strict_types=1);

use App\Shared\Http\ApiExceptionMiddleware;
use App\Web;
use App\Web\Shared\Middleware\AdminMiddleware;
use App\Web\Shared\Middleware\AuthMiddleware;
use App\Web\Shared\Middleware\OperationLogMiddleware;
use Yiisoft\Router\Group;
use Yiisoft\Router\Route;

return [
    // 首页：跳转由前端根据登录态处理，这里直接渲染登录页作为入口。
    Route::get('/')
        ->action(Web\Page\LoginPageAction::class)
        ->name('home'),

    // 页面路由（返回 HTML 壳）。
    Route::get('/login')
        ->action(Web\Page\LoginPageAction::class)
        ->name('page.login'),
    Route::get('/users')
        ->action(Web\Page\UsersPageAction::class)
        ->name('page.users'),
    Route::get('/suppliers')
        ->action(Web\Page\SuppliersPageAction::class)
        ->name('page.suppliers'),
    Route::get('/menus')
        ->action(Web\Page\MenusPageAction::class)
        ->name('page.menus'),
    Route::get('/profile')
        ->action(Web\Page\ProfilePageAction::class)
        ->name('page.profile'),
    Route::get('/ordering')
        ->action(Web\Page\OrderingPageAction::class)
        ->name('page.ordering'),
    Route::get('/orders')
        ->action(Web\Page\OrdersPageAction::class)
        ->name('page.orders'),
    Route::get('/summary')
        ->action(Web\Page\SummaryPageAction::class)
        ->name('page.summary'),
    Route::get('/logs')
        ->action(Web\Page\LogsPageAction::class)
        ->name('page.logs'),

    // API 分组：统一异常处理（转 JSON + 日志）包裹全部接口；
    // 操作日志中间件位于其内侧（先声明者在外层）：异常先被记录、再由外层转统一 JSON。
    Group::create('/api')
        ->middleware(ApiExceptionMiddleware::class)
        ->middleware(OperationLogMiddleware::class)
        ->routes(
            // 认证相关。
            Route::post('/auth/login')
                ->action(Web\Auth\LoginAction::class)
                ->name('api.auth.login'),
            Route::post('/auth/logout')
                ->middleware(AuthMiddleware::class)
                ->action(Web\Auth\LogoutAction::class)
                ->name('api.auth.logout'),
            Route::get('/auth/me')
                ->middleware(AuthMiddleware::class)
                ->action(Web\Auth\MeAction::class)
                ->name('api.auth.me'),

            // 个人自助（登录即可）。
            Route::get('/profile')
                ->middleware(AuthMiddleware::class)
                ->action(Web\Profile\ProfileAction::class)
                ->name('api.profile.get'),
            Route::patch('/profile/password')
                ->middleware(AuthMiddleware::class)
                ->action(Web\Profile\ChangePasswordAction::class)
                ->name('api.profile.password'),

            // 用户管理（需管理员）。
            Route::get('/users')
                ->middleware(AdminMiddleware::class)
                ->action(Web\UserAdmin\ListAction::class)
                ->name('api.users.list'),
            Route::post('/users')
                ->middleware(AdminMiddleware::class)
                ->action(Web\UserAdmin\CreateAction::class)
                ->name('api.users.create'),
            Route::put('/users/{id:\d+}')
                ->middleware(AdminMiddleware::class)
                ->action(Web\UserAdmin\UpdateAction::class)
                ->name('api.users.update'),
            Route::patch('/users/{id:\d+}/status')
                ->middleware(AdminMiddleware::class)
                ->action(Web\UserAdmin\SetStatusAction::class)
                ->name('api.users.status'),
            Route::patch('/users/{id:\d+}/password')
                ->middleware(AdminMiddleware::class)
                ->action(Web\UserAdmin\ResetPasswordAction::class)
                ->name('api.users.password'),
            Route::patch('/users/{id:\d+}/admin')
                ->middleware(AdminMiddleware::class)
                ->action(Web\UserAdmin\SetAdminAction::class)
                ->name('api.users.admin'),

            // 供应商与菜单管理（需管理员）。
            Route::get('/meal-suppliers')
                ->middleware(AdminMiddleware::class)
                ->action(Web\SupplierAdmin\ListAction::class)
                ->name('api.meal-suppliers.list'),
            Route::post('/meal-suppliers')
                ->middleware(AdminMiddleware::class)
                ->action(Web\SupplierAdmin\SaveAction::class)
                ->name('api.meal-suppliers.save'),
            Route::put('/meal-suppliers/{id:\d+}')
                ->middleware(AdminMiddleware::class)
                ->action(Web\SupplierAdmin\SaveAction::class)
                ->name('api.meal-suppliers.update'),
            Route::patch('/meal-suppliers/{id:\d+}/status')
                ->middleware(AdminMiddleware::class)
                ->action(Web\SupplierAdmin\SetStatusAction::class)
                ->name('api.meal-suppliers.status'),
            Route::get('/meal-menus/week')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\WeekAction::class)
                ->name('api.meal-menus.week'),
            Route::put('/meal-menus')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\SaveAction::class)
                ->name('api.meal-menus.save'),
            Route::post('/meal-menus/{id:\d+}/publish')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\PublishAction::class)
                ->name('api.meal-menus.publish'),
            Route::post('/meal-menus/{id:\d+}/emergency-publish')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\EmergencyPublishAction::class)
                ->name('api.meal-menus.emergency-publish'),
            Route::delete('/meal-menus/{id:\d+}')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\DeleteAction::class)
                ->name('api.meal-menus.delete'),
            Route::post('/meal-menus/{id:\d+}/withdraw')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\WithdrawAction::class)
                ->name('api.meal-menus.withdraw'),
            Route::post('/meal-menus/{id:\d+}/emergency-cancel')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\EmergencyCancelAction::class)
                ->name('api.meal-menus.emergency-cancel'),
            Route::post('/meal-days/{date:\d{4}-\d{2}-\d{2}}/publish')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\PublishDayAction::class)
                ->name('api.meal-days.publish'),
            Route::post('/meal-menus/copy')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\CopyMenuAction::class)
                ->name('api.meal-menus.copy'),
            Route::post('/meal-menus/copy-week')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\CopyWeekAction::class)
                ->name('api.meal-menus.copy-week'),
            Route::post('/meal-days/{date:\d{4}-\d{2}-\d{2}}/{mealType:\d+}/no-service')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\NoServiceAction::class)
                ->name('api.meal-slots.no-service'),
            Route::post('/meal-days/{date:\d{4}-\d{2}-\d{2}}/{mealType:\d+}/serving')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MenuAdmin\ServingAction::class)
                ->name('api.meal-slots.serving'),

            // 后续点餐页面读取已发布菜单（登录用户统一可见）。
            Route::get('/meal-menus/published')
                ->middleware(AuthMiddleware::class)
                ->action(Web\MenuQuery\PublishedAction::class)
                ->name('api.meal-menus.published'),

            // 员工点餐与全员只读记录（所有启用登录员工可用）。
            Route::get('/meal-ordering/overview')
                ->middleware(AuthMiddleware::class)
                ->action(Web\MealOrdering\OverviewAction::class)
                ->name('api.meal-ordering.overview'),
            Route::put('/meal-orders/{date:\d{4}-\d{2}-\d{2}}/{mealType:\d+}')
                ->middleware(AuthMiddleware::class)
                ->action(Web\MealOrder\SaveAction::class)
                ->name('api.meal-orders.save'),
            Route::post('/meal-orders/{id:\d+}/cancel')
                ->middleware(AuthMiddleware::class)
                ->action(Web\MealOrder\CancelAction::class)
                ->name('api.meal-orders.cancel'),
            Route::get('/meal-orders')
                ->middleware(AuthMiddleware::class)
                ->action(Web\MealOrder\ListAction::class)
                ->name('api.meal-orders.list'),
            Route::get('/meal-orders/{id:\d+}/revisions')
                ->middleware(AuthMiddleware::class)
                ->action(Web\MealOrder\RevisionsAction::class)
                ->name('api.meal-orders.revisions'),

            // 点餐汇总与 CSV 导出（需管理员）。
            Route::get('/meal-summary/dishes')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MealSummary\DishesAction::class)
                ->name('api.meal-summary.dishes'),
            Route::get('/meal-summary/detail')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MealSummary\DetailAction::class)
                ->name('api.meal-summary.detail'),
            Route::get('/meal-summary/users')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MealSummary\UsersAction::class)
                ->name('api.meal-summary.users'),
            Route::get('/meal-summary/missing')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MealSummary\MissingAction::class)
                ->name('api.meal-summary.missing'),
            Route::get('/meal-summary/export')
                ->middleware(AdminMiddleware::class)
                ->action(Web\MealSummary\ExportAction::class)
                ->name('api.meal-summary.export'),

            // 操作日志查询（需管理员；GET 请求本身不产生日志记录）。
            Route::get('/operation-logs')
                ->middleware(AdminMiddleware::class)
                ->action(Web\OperationLog\ListAction::class)
                ->name('api.operation-logs.list'),
        ),
];
