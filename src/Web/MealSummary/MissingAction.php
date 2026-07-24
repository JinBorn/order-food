<?php

declare(strict_types=1);

namespace App\Web\MealSummary;

use App\MealSummary\SummaryFilter;
use App\MealSummary\SummaryService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 未点名单视图:有有效发布菜单且未停餐的餐次中,尚无有效订单的启用用户。
 */
final readonly class MissingAction
{
    public function __construct(private SummaryService $summaries) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $filter = SummaryFilter::fromQuery(
            dateFrom: $input->queryString('date_from'),
            dateTo: $input->queryString('date_to'),
            mealType: $input->queryIntOrNull('meal_type'),
            branch: $input->queryIntOrNull('branch'),
            keyword: $input->queryString('keyword'),
        );

        return ApiResponse::success($this->summaries->missing($filter));
    }
}
