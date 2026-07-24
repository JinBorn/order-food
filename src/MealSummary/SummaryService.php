<?php

declare(strict_types=1);

namespace App\MealSummary;

use App\MealOrder\MealOrder;
use App\Shared\Exception\ValidationException;
use App\User\User;

/**
 * 点餐汇总编排:四个视图与 CSV 导出复用同一查询口径,保证所见即所得。
 */
final readonly class SummaryService
{
    public function __construct(private SummaryRepository $summaries) {}

    /**
     * 供应商报数:按「日期+餐次+供应商」分组,组内按菜名聚合份数。
     *
     * @return array{groups: list<array{meal_date: string, meal_type: int, meal_type_name: string, supplier_id: int|null, supplier_name: string, total_orders: int, total_items: int, dishes: list<array{name: string, category: int, category_name: string, count: int}>}>}
     */
    public function dishes(SummaryFilter $filter): array
    {
        // 两条查询按 (日期, 餐次, 供应商) 归并:菜品行必属于某个合计组(合计组是其超集)。
        $dishesByGroup = [];
        $itemTotals = [];
        foreach ($this->summaries->dishRows($filter) as $row) {
            $key = $row['meal_date'] . '|' . $row['meal_type'] . '|' . ($row['supplier_id'] ?? 0);
            $dishesByGroup[$key][] = [
                'name' => $row['name'],
                'category' => $row['category'],
                'category_name' => $row['category_name'],
                'count' => $row['count'],
            ];
            $itemTotals[$key] = ($itemTotals[$key] ?? 0) + $row['count'];
        }

        $groups = [];
        foreach ($this->summaries->dishGroupTotals($filter) as $total) {
            $key = $total['meal_date'] . '|' . $total['meal_type'] . '|' . ($total['supplier_id'] ?? 0);
            $groups[] = [
                'meal_date' => $total['meal_date'],
                'meal_type' => $total['meal_type'],
                'meal_type_name' => MealOrder::mealTypeName($total['meal_type']),
                'supplier_id' => $total['supplier_id'],
                'supplier_name' => $total['supplier_name'],
                'total_orders' => $total['order_count'],
                'total_items' => $itemTotals[$key] ?? 0,
                'dishes' => $dishesByGroup[$key] ?? [],
            ];
        }

        return ['groups' => $groups];
    }

    /**
     * 发餐明细:按「日期+餐次」分组,一行 = 一人一餐。
     *
     * @return array{groups: list<array{meal_date: string, meal_type: int, meal_type_name: string, orders: list<array{user_id: int, user_name: string, branch: int, supplier_name: string, items: list<string>, updated_at: string}>}>}
     */
    public function detail(SummaryFilter $filter): array
    {
        $orders = $this->summaries->detailOrders($filter);
        $itemsByOrder = $this->summaries->itemsByOrderIds(
            array_map(static fn(array $order): int => $order['id'], $orders),
        );

        $groups = [];
        foreach ($orders as $order) {
            $key = $order['meal_date'] . '|' . $order['meal_type'];
            $groups[$key] ??= [
                'meal_date' => $order['meal_date'],
                'meal_type' => $order['meal_type'],
                'meal_type_name' => MealOrder::mealTypeName($order['meal_type']),
                'orders' => [],
            ];
            $groups[$key]['orders'][] = [
                'user_id' => $order['user_id'],
                'user_name' => $order['user_name'],
                'branch' => $order['branch'],
                'supplier_name' => $order['supplier_name'],
                'items' => $itemsByOrder[$order['id']] ?? [],
                'updated_at' => $order['updated_at'],
            ];
        }

        return ['groups' => array_values($groups)];
    }

    /**
     * 按人统计:日期范围内每个启用用户一行,0 次也显示。
     *
     * @return array{items: list<array{user_id: int, user_name: string, branch: int, breakfast_count: int, lunch_count: int, dinner_count: int, total_count: int}>}
     */
    public function users(SummaryFilter $filter): array
    {
        return ['items' => $this->summaries->userCounts($filter)];
    }

    /**
     * 未点名单:仅「有有效发布菜单且未停餐」的餐次产生名单,并标注催办原因。
     *
     * @return array{groups: list<array{meal_date: string, meal_type: int, meal_type_name: string, users: list<array{user_id: int, user_name: string, branch: int, reason: string}>}>}
     */
    public function missing(SummaryFilter $filter): array
    {
        $groups = [];
        foreach ($this->summaries->missingRows($filter) as $row) {
            $key = $row['meal_date'] . '|' . $row['meal_type'];
            $groups[$key] ??= [
                'meal_date' => $row['meal_date'],
                'meal_type' => $row['meal_type'],
                'meal_type_name' => MealOrder::mealTypeName($row['meal_type']),
                'users' => [],
            ];
            $groups[$key]['users'][] = [
                'user_id' => $row['user_id'],
                'user_name' => $row['user_name'],
                'branch' => $row['branch'],
                // 从未创建订单 → 「未点餐」;存在非 ACTIVE 订单 → 显示其状态名,便于催办。
                'reason' => $row['order_status'] === null ? '未点餐' : MealOrder::statusName($row['order_status']),
            ];
        }

        return ['groups' => array_values($groups)];
    }

    /**
     * CSV 导出:按视图分派到与页面相同的查询方法,列定义与页面数据同源。
     *
     * @return array{filename: string, headers: list<string>, rows: list<list<int|string>>}
     */
    public function export(string $view, SummaryFilter $filter): array
    {
        [$headers, $rows] = match ($view) {
            'dishes' => [['日期', '餐次', '供应商', '菜名', '类别', '份数'], $this->dishExportRows($filter)],
            'detail' => [['日期', '餐次', '姓名', '部门', '供应商', '菜品', '更新时间'], $this->detailExportRows($filter)],
            'users' => [['姓名', '部门', '早餐次数', '午餐次数', '晚餐次数', '合计'], $this->userExportRows($filter)],
            'missing' => [['日期', '餐次', '姓名', '部门', '原因'], $this->missingExportRows($filter)],
            default => throw new ValidationException('导出视图不合法'),
        };

        return [
            // 纯 ASCII 文件名,避免跨浏览器的 Content-Disposition 编码问题。
            'filename' => sprintf('meal-summary-%s-%s_%s.csv', $view, $filter->dateFrom, $filter->dateTo),
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /** @return list<list<int|string>> */
    private function dishExportRows(SummaryFilter $filter): array
    {
        $rows = [];
        foreach ($this->dishes($filter)['groups'] as $group) {
            foreach ($group['dishes'] as $dish) {
                $rows[] = [
                    $group['meal_date'],
                    $group['meal_type_name'],
                    $group['supplier_name'],
                    $dish['name'],
                    $dish['category_name'],
                    $dish['count'],
                ];
            }
            // 每组末尾追加合计行:菜名列固定「合计」,类别列留空,份数 = 组内份数合计。
            $rows[] = [
                $group['meal_date'],
                $group['meal_type_name'],
                $group['supplier_name'],
                '合计',
                '',
                $group['total_items'],
            ];
        }

        return $rows;
    }

    /** @return list<list<int|string>> */
    private function detailExportRows(SummaryFilter $filter): array
    {
        $rows = [];
        foreach ($this->detail($filter)['groups'] as $group) {
            foreach ($group['orders'] as $order) {
                $rows[] = [
                    $group['meal_date'],
                    $group['meal_type_name'],
                    $order['user_name'],
                    $this->branchName($order['branch']),
                    $order['supplier_name'],
                    implode('、', $order['items']),
                    $order['updated_at'],
                ];
            }
        }

        return $rows;
    }

    /** @return list<list<int|string>> */
    private function userExportRows(SummaryFilter $filter): array
    {
        $rows = [];
        foreach ($this->users($filter)['items'] as $item) {
            $rows[] = [
                $item['user_name'],
                $this->branchName($item['branch']),
                $item['breakfast_count'],
                $item['lunch_count'],
                $item['dinner_count'],
                $item['total_count'],
            ];
        }

        return $rows;
    }

    /** @return list<list<int|string>> */
    private function missingExportRows(SummaryFilter $filter): array
    {
        $rows = [];
        foreach ($this->missing($filter)['groups'] as $group) {
            foreach ($group['users'] as $user) {
                $rows[] = [
                    $group['meal_date'],
                    $group['meal_type_name'],
                    $user['user_name'],
                    $this->branchName($user['branch']),
                    $user['reason'],
                ];
            }
        }

        return $rows;
    }

    /**
     * 部门中文名(复用 User::BRANCH 映射,不另建映射)。
     */
    private function branchName(int $branch): string
    {
        return User::BRANCH[$branch] ?? '未知';
    }
}
