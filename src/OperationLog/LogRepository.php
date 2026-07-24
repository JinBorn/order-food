<?php

declare(strict_types=1);

namespace App\OperationLog;

use Yiisoft\Db\Connection\ConnectionInterface;

/**
 * 操作日志分页查询。
 *
 * 手写参数化 SQL（沿用 OrderRepository 风格）。表名必须用 {{%oa_...}} 前缀模板：
 * 库内存在无前缀的旧系统同名表风险，写裸表名会误读旧数据。
 */
final readonly class LogRepository
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * 按筛选条件分页查询（count + 页数据）。
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(LogFilter $filter): array
    {
        [$where, $params] = $this->where($filter);
        $total = (int) $this->db->createCommand(
            'SELECT COUNT(*) FROM {{%oa_operation_logs}} WHERE ' . $where,
            $params,
        )->queryScalar();

        $params[':limit'] = $filter->pageSize;
        $params[':offset'] = ($filter->page - 1) * $filter->pageSize;
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<SQL
            SELECT id, user_id, username, real_name, module, route, action, method,
                   target, params, result, code, message, ip, created_at
            FROM {{%oa_operation_logs}}
            WHERE {$where}
            ORDER BY created_at DESC, id DESC
            LIMIT :limit OFFSET :offset
            SQL, $params)->queryAll();

        return ['items' => $rows, 'total' => $total];
    }

    /**
     * 组装 WHERE 子句与绑定参数（时间范围恒有，其余条件可选）。
     *
     * @return array{0: string, 1: array<non-empty-string, mixed>}
     */
    private function where(LogFilter $filter): array
    {
        // 筛选按日期字符串比较：created_at ∈ [from 00:00:00, to 23:59:59]。
        $conditions = ['created_at >= :from', 'created_at <= :to'];
        /** @var array<non-empty-string, mixed> $params */
        $params = [
            ':from' => $filter->dateFrom . ' 00:00:00',
            ':to' => $filter->dateTo . ' 23:59:59',
        ];
        if ($filter->keyword !== '') {
            // 同一关键字绑定两个占位符：原生 prepare 下命名参数不可复用。
            $conditions[] = '(username LIKE :kwUsername OR real_name LIKE :kwRealName)';
            $params[':kwUsername'] = '%' . $filter->keyword . '%';
            $params[':kwRealName'] = '%' . $filter->keyword . '%';
        }
        if ($filter->module !== '') {
            $conditions[] = 'module = :module';
            $params[':module'] = $filter->module;
        }
        if ($filter->result !== null) {
            $conditions[] = 'result = :result';
            $params[':result'] = $filter->result;
        }

        return [implode(' AND ', $conditions), $params];
    }
}
