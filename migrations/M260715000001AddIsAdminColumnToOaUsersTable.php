<?php

declare(strict_types=1);

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;

/**
 * oa_users 表新增管理员标记字段 is_admin。
 *
 * 权限模型：branch=1（技术部）整体拥有管理权限，is_admin=1 可按用户单独授予。
 */
final class M260715000001AddIsAdminColumnToOaUsersTable implements RevertibleMigrationInterface
{
    public function up(MigrationBuilder $b): void
    {
        $b->addColumn(
            '{{%oa_users}}',
            'is_admin',
            "smallint NOT NULL DEFAULT 0 COMMENT '管理员标记：0=否，1=是' AFTER `status`",
        );
    }

    public function down(MigrationBuilder $b): void
    {
        $b->dropColumn('{{%oa_users}}', 'is_admin');
    }
}
