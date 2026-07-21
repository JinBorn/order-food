<?php

declare(strict_types=1);

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;

/**
 * 创建 oa_users 表（用户表）。
 *
 * 复刻旧点餐系统的原始建表结构（不含 is_admin —— is_admin 由后续迁移
 * {@see M260715000001AddIsAdminColumnToOaUsersTable} 增补）。这样：
 *  - 全新安装：本迁移建原始表 → AddIsAdmin 迁移加列，最终结构与接管的旧库一致。
 *  - 接管旧库：表已存在，本迁移检测到后跳过建表，不触碰真实数据。
 *
 * 时间戳前缀（000000）刻意早于 AddIsAdmin（000001），保证 ksort 排序后先建表再加列。
 *
 * 密码规则（业务层）：md5(auth_key . password)，auth_key 为每用户盐。
 */
final class M260715000000CreateOaUsersTable implements RevertibleMigrationInterface
{
    private const TABLE = '{{%oa_users}}';

    public function up(MigrationBuilder $b): void
    {
        // 幂等：接管旧库时表已存在，跳过建表，避免 CREATE TABLE 撞已存在表而失败。
        if ($b->getDb()->getTableSchema(self::TABLE, true) !== null) {
            return;
        }

        $b->execute(
            <<<SQL
            CREATE TABLE {{%oa_users}} (
                `id` int NOT NULL AUTO_INCREMENT,
                `username` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '用户名',
                `real_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '' COMMENT '姓名',
                `password` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
                `auth_key` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
                `access_token` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '',
                `branch` smallint NOT NULL DEFAULT 0 COMMENT '部门',
                `status` smallint NOT NULL DEFAULT 0 COMMENT '状态',
                `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
                `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '更新时间',
                PRIMARY KEY (`id`) USING BTREE,
                UNIQUE KEY `username` (`username`) USING BTREE,
                KEY `branch` (`branch`) USING BTREE,
                KEY `status` (`status`) USING BTREE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci ROW_FORMAT=DYNAMIC
            SQL
        );
    }

    public function down(MigrationBuilder $b): void
    {
        // 仅在表存在时删除；接管场景通常不会回滚到删表。
        if ($b->getDb()->getTableSchema(self::TABLE, true) !== null) {
            $b->dropTable(self::TABLE);
        }
    }
}
