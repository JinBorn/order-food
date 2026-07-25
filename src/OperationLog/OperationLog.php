<?php

declare(strict_types=1);

namespace App\OperationLog;

/**
 * 操作日志常量与映射（对应 oa_operation_logs 表）。
 *
 * 说明：
 *  - 动作名/模块以「快照」落库：映射后续变更不影响历史记录的展示口径。
 *  - 新增写路由必须同步登记 {@see self::ROUTE_ACTIONS} 与 {@see self::ROUTE_MODULES}；
 *    漏配时记录仍会产生（动作列兜底显示路由名原文，模块归 other），可后补映射。
 */
final class OperationLog
{
    /** 结果：成功。 */
    public const RESULT_SUCCESS = 1;

    /** 结果：失败。 */
    public const RESULT_FAILURE = 0;

    /** 结果映射。 */
    public const RESULTS = [
        self::RESULT_SUCCESS => '成功',
        self::RESULT_FAILURE => '失败',
    ];

    /** 模块枚举值（落库为字符串，便于直读）。 */
    public const MODULE_AUTH = 'auth';
    public const MODULE_PROFILE = 'profile';
    public const MODULE_USERS = 'users';
    public const MODULE_SUPPLIERS = 'suppliers';
    public const MODULE_MENUS = 'menus';
    public const MODULE_ORDERS = 'orders';
    public const MODULE_SUMMARY = 'summary';
    public const MODULE_OTHER = 'other';

    /** 模块中文名映射。 */
    public const MODULES = [
        self::MODULE_AUTH => '认证',
        self::MODULE_PROFILE => '个人',
        self::MODULE_USERS => '用户管理',
        self::MODULE_SUPPLIERS => '供应商',
        self::MODULE_MENUS => '菜单',
        self::MODULE_ORDERS => '点餐',
        self::MODULE_SUMMARY => '点餐汇总',
        self::MODULE_OTHER => '其他',
    ];

    /**
     * 需要记录的 GET 路由白名单（数据导出类端点）。
     *
     * 导出虽是只读请求，但属于数据外流行为，审计价值高（谁在何时按什么筛选条件导走了数据），
     * 因此突破「GET 不记录」的默认口径。新增导出类 GET 端点必须同步登记此清单与两张映射表。
     */
    public const LOGGED_GET_ROUTES = ['api.meal-summary.export'];

    /** 参数摘要中需脱敏的键（值统一替换为 ***，全小写比较）。confirm_password 为本项目确认密码字段实名。 */
    public const SENSITIVE_KEYS = ['password', 'new_password', 'old_password', 'password_confirm', 'confirm_password'];

    /**
     * 路由名 → 中文动作名（routes.php 全部写端点，与之逐一对账）。
     *
     * 未映射路由记录路由名原文兜底（见 {@see self::actionName()}）。
     */
    public const ROUTE_ACTIONS = [
        // 认证。
        'api.auth.login' => '登录',
        'api.auth.logout' => '登出',
        // 个人。
        'api.profile.password' => '修改个人密码',
        // 用户管理。
        'api.users.create' => '创建用户',
        'api.users.update' => '更新用户',
        'api.users.status' => '启停用户',
        'api.users.password' => '重置密码',
        'api.users.admin' => '设置管理员',
        // 供应商。
        'api.meal-suppliers.save' => '新建供应商',
        'api.meal-suppliers.update' => '更新供应商',
        'api.meal-suppliers.status' => '启停供应商',
        // 菜单。
        'api.meal-menus.save' => '保存菜单草稿',
        'api.meal-menus.publish' => '发布菜单',
        'api.meal-menus.emergency-publish' => '紧急发布',
        'api.meal-menus.withdraw' => '撤回菜单',
        'api.meal-menus.emergency-cancel' => '紧急取消',
        'api.meal-menus.delete' => '删除菜单',
        'api.meal-menus.copy' => '复制菜单',
        'api.meal-menus.copy-week' => '复制整周',
        'api.meal-days.publish' => '按天发布',
        'api.meal-slots.no-service' => '设为停餐',
        'api.meal-slots.serving' => '恢复供餐',
        // 点餐。
        'api.meal-orders.save' => '保存点餐',
        'api.meal-orders.cancel' => '取消点餐',
        // 点餐汇总（GET 白名单,见 LOGGED_GET_ROUTES）。
        'api.meal-summary.export' => '导出汇总 CSV',
    ];

    /** 路由名 → 模块（按路由名精确映射，未知归 other）。 */
    public const ROUTE_MODULES = [
        'api.auth.login' => self::MODULE_AUTH,
        'api.auth.logout' => self::MODULE_AUTH,
        'api.profile.password' => self::MODULE_PROFILE,
        'api.users.create' => self::MODULE_USERS,
        'api.users.update' => self::MODULE_USERS,
        'api.users.status' => self::MODULE_USERS,
        'api.users.password' => self::MODULE_USERS,
        'api.users.admin' => self::MODULE_USERS,
        'api.meal-suppliers.save' => self::MODULE_SUPPLIERS,
        'api.meal-suppliers.update' => self::MODULE_SUPPLIERS,
        'api.meal-suppliers.status' => self::MODULE_SUPPLIERS,
        'api.meal-menus.save' => self::MODULE_MENUS,
        'api.meal-menus.publish' => self::MODULE_MENUS,
        'api.meal-menus.emergency-publish' => self::MODULE_MENUS,
        'api.meal-menus.withdraw' => self::MODULE_MENUS,
        'api.meal-menus.emergency-cancel' => self::MODULE_MENUS,
        'api.meal-menus.delete' => self::MODULE_MENUS,
        'api.meal-menus.copy' => self::MODULE_MENUS,
        'api.meal-menus.copy-week' => self::MODULE_MENUS,
        'api.meal-days.publish' => self::MODULE_MENUS,
        'api.meal-slots.no-service' => self::MODULE_MENUS,
        'api.meal-slots.serving' => self::MODULE_MENUS,
        'api.meal-orders.save' => self::MODULE_ORDERS,
        'api.meal-orders.cancel' => self::MODULE_ORDERS,
        'api.meal-summary.export' => self::MODULE_SUMMARY,
    ];

    /**
     * 路由名转中文动作名；未映射路由返回路由名原文兜底。
     */
    public static function actionName(string $route): string
    {
        return self::ROUTE_ACTIONS[$route] ?? $route;
    }

    /**
     * 路由名转所属模块；未映射路由归 other。
     */
    public static function moduleForRoute(string $route): string
    {
        return self::ROUTE_MODULES[$route] ?? self::MODULE_OTHER;
    }

    /**
     * 模块枚举值转中文名；未知枚举回显原值（兼容历史数据）。
     */
    public static function moduleName(string $module): string
    {
        return self::MODULES[$module] ?? $module;
    }

    /**
     * 结果值转中文名。
     */
    public static function resultName(int $result): string
    {
        return self::RESULTS[$result] ?? '未知';
    }

    /**
     * 模块筛选下拉选项（与后端枚举单源，接口返回给前端）。
     *
     * @return list<array{value: string, label: string}>
     */
    public static function moduleOptions(): array
    {
        $options = [];
        foreach (self::MODULES as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }
}
