<?php

declare(strict_types=1);

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;

/**
 * 创建操作日志表（审计流水）。
 *
 * 记录全部写操作与认证事件（动作级颗粒度，不含变更 diff），长期保留、无清理机制。
 * 无外键：日志独立于业务表，操作人后来改名或删除不影响历史（用户名/姓名已快照落库）。
 */
final class M260724000001CreateOaOperationLogsTable implements RevertibleMigrationInterface
{
    public function up(MigrationBuilder $b): void
    {
        // 幂等建表：表已存在（重复执行/环境差异）则跳过，避免 CREATE TABLE 撞表失败。
        if ($b->getDb()->getTableSchema('{{%oa_operation_logs}}', true) !== null) {
            return;
        }

        $b->execute(<<<'SQL'
            CREATE TABLE {{%oa_operation_logs}} (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
                `user_id` INT NULL COMMENT '操作人ID（登录失败/匿名为空）',
                `username` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '操作人用户名/登录尝试名快照',
                `real_name` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '操作人姓名快照',
                `module` VARCHAR(20) NOT NULL COMMENT '模块：auth/profile/users/suppliers/menus/orders/other',
                `route` VARCHAR(80) NOT NULL COMMENT '路由名',
                `action` VARCHAR(60) NOT NULL COMMENT '中文动作名快照',
                `method` VARCHAR(8) NOT NULL COMMENT 'HTTP方法',
                `target` VARCHAR(160) NOT NULL DEFAULT '' COMMENT '目标摘要（路由参数）',
                `params` JSON NULL COMMENT '请求参数摘要（脱敏后）',
                `result` SMALLINT NOT NULL COMMENT '结果：1成功 0失败',
                `code` INT NOT NULL COMMENT '业务码（成功200/失败业务码/500）',
                `message` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '失败消息（成功为空）',
                `ip` VARCHAR(45) NOT NULL DEFAULT '' COMMENT '客户端IP',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '记录时间',
                PRIMARY KEY (`id`),
                KEY `idx_operation_log_created` (`created_at`),
                KEY `idx_operation_log_user` (`user_id`, `created_at`),
                KEY `idx_operation_log_module` (`module`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='操作日志（审计流水）'
            SQL);
    }

    public function down(MigrationBuilder $b): void
    {
        $b->execute('DROP TABLE IF EXISTS {{%oa_operation_logs}}');
    }
}
