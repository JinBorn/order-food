<?php

declare(strict_types=1);

namespace App\OperationLog;

use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

/**
 * 操作日志写入器。
 *
 * 唯一职责：把一条日志行写入 oa_operation_logs。
 * 内部全程 try-catch，写库失败仅记 runtime error 日志，**绝不抛出**——
 * 审计流水的落库失败不允许影响业务请求（AC6）。
 */
final readonly class LogRecorder
{
    public function __construct(
        private ConnectionInterface $db,
        private LoggerInterface $logger,
    ) {}

    /**
     * 写入一条操作日志；失败时静默降级为 runtime error 日志。
     *
     * @param array<string, mixed> $row 与表列同名的属性数组
     */
    public function record(array $row): void
    {
        try {
            $this->db->createCommand()->insert('{{%oa_operation_logs}}', $row)->execute();
        } catch (Throwable $e) {
            $this->logger->error(
                '操作日志写入失败：' . $e->getMessage(),
                ['exception' => $e, 'row' => $row],
            );
        }
    }
}
