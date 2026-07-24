<?php

declare(strict_types=1);

namespace App\Web\MealSummary;

use App\MealSummary\SummaryFilter;
use App\MealSummary\SummaryService;
use App\Shared\Http\Body;
use App\Shared\Http\RequestInput;
use HttpSoft\Message\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Yiisoft\Http\Header;

/**
 * 汇总 CSV 导出:与四个视图共用 SummaryService 查询口径(所见即所得)。
 *
 * 不走 ApiResponse:直接输出 text/csv 附件,响应体前缀 UTF-8 BOM,
 * 保证 Excel 双击打开中文不乱码;文件名为纯 ASCII。
 * 先完成全部查询与 CSV 组装再构造响应,异常仍由 ApiExceptionMiddleware 统一转 JSON,无半截文件风险。
 */
final readonly class ExportAction
{
    /** UTF-8 BOM,Excel 依据它识别 UTF-8 编码。 */
    private const UTF8_BOM = "\xEF\xBB\xBF";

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
        $export = $this->summaries->export($input->queryString('view'), $filter);

        return (new Response())
            ->withHeader(Header::CONTENT_TYPE, 'text/csv; charset=UTF-8')
            ->withHeader(Header::CONTENT_DISPOSITION, 'attachment; filename="' . $export['filename'] . '"')
            ->withBody(Body::create(self::UTF8_BOM . $this->csv($export['headers'], $export['rows'])));
    }

    /**
     * @param list<string> $headers
     * @param list<list<int|string>> $rows
     */
    private function csv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('无法创建 CSV 缓冲流');
        }
        fputcsv($stream, $headers);
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv === false ? '' : $csv;
    }
}
