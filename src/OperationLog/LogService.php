<?php

declare(strict_types=1);

namespace App\OperationLog;

use function is_array;
use function is_string;
use function json_decode;

/**
 * 操作日志查询编排：分页行组装 + 模块下拉选项输出。
 */
final readonly class LogService
{
    public function __construct(private LogRepository $logs) {}

    /**
     * 分页查询，输出结构化行（动作/模块中文、结果名称、参数摘要解码）。
     *
     * @return array{
     *     items: list<array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     page_size: int,
     *     module_options: list<array{value: string, label: string}>
     * }
     */
    public function list(LogFilter $filter): array
    {
        ['items' => $rows, 'total' => $total] = $this->logs->list($filter);

        $items = [];
        foreach ($rows as $row) {
            $module = (string) ($row['module'] ?? '');
            $result = (int) ($row['result'] ?? OperationLog::RESULT_FAILURE);
            $username = (string) ($row['username'] ?? '');
            $realName = (string) ($row['real_name'] ?? '');
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'user_id' => $row['user_id'] === null ? null : (int) $row['user_id'],
                // 页面显示优先姓名快照，无姓名回退用户名（登录失败记录仅有尝试名）。
                'user_name' => $realName !== '' ? $realName : $username,
                'username' => $username,
                'module' => $module,
                'module_name' => OperationLog::moduleName($module),
                'route' => (string) ($row['route'] ?? ''),
                'action' => (string) ($row['action'] ?? ''),
                'method' => (string) ($row['method'] ?? ''),
                'target' => (string) ($row['target'] ?? ''),
                'result' => $result,
                'result_name' => OperationLog::resultName($result),
                'code' => (int) ($row['code'] ?? 0),
                'message' => (string) ($row['message'] ?? ''),
                'ip' => (string) ($row['ip'] ?? ''),
                'params' => $this->decodeParams($row['params'] ?? null),
            ];
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $filter->page,
            'page_size' => $filter->pageSize,
            'module_options' => OperationLog::moduleOptions(),
        ];
    }

    /**
     * 参数摘要 JSON 解码；空值或解码失败返回 null。
     *
     * @return array<array-key, mixed>|null
     */
    private function decodeParams(mixed $raw): ?array
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}
