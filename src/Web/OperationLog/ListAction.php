<?php

declare(strict_types=1);

namespace App\Web\OperationLog;

use App\OperationLog\LogFilter;
use App\OperationLog\LogService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 操作日志查询接口：GET /api/operation-logs（需管理员）。
 */
final readonly class ListAction
{
    public function __construct(private LogService $logs) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $filter = LogFilter::fromQuery(
            dateFrom: $input->queryString('date_from'),
            dateTo: $input->queryString('date_to'),
            keyword: $input->queryString('keyword'),
            module: $input->queryString('module'),
            result: $input->queryIntOrNull('result'),
            page: $input->queryInt('page', 1),
            pageSize: $input->queryInt('page_size', LogFilter::DEFAULT_PAGE_SIZE),
        );

        return ApiResponse::success($this->logs->list($filter));
    }
}
