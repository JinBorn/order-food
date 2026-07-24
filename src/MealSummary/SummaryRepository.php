<?php

declare(strict_types=1);

namespace App\MealSummary;

use App\MealOrder\MealOrder;
use App\User\User;
use Yiisoft\Db\Connection\ConnectionInterface;

/**
 * 点餐汇总聚合查询。
 *
 * 手写参数化 SQL(沿用 OrderRepository 风格)。表名必须用 {{%oa_...}} 前缀模板:
 * 库内存在无前缀的旧系统同名表,写裸表名会误读旧数据。
 * 统计口径:有效数据仅 status=1「已点餐」(spec meal-order-guidelines §3)。
 */
final readonly class SummaryRepository
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * 供应商报数:按「日期+餐次+供应商+菜名快照」聚合份数。
     *
     * @return list<array{meal_date: string, meal_type: int, supplier_id: int|null, supplier_name: string, name: string, category: int, category_name: string, count: int}>
     */
    public function dishRows(SummaryFilter $filter): array
    {
        [$where, $params] = $this->orderWhere($filter);
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<SQL
            SELECT o.meal_date, o.meal_type, o.supplier_id, sp.name AS supplier_name,
                   i.name, i.category, i.category_name,
                   COUNT(*) AS cnt, MIN(i.sort_order) AS sort_hint
            FROM {{%oa_meal_orders}} o
            INNER JOIN {{%oa_meal_order_items}} i ON i.order_id = o.id
            INNER JOIN {{%oa_users}} u ON u.id = o.user_id
            LEFT JOIN {{%oa_meal_suppliers}} sp ON sp.id = o.supplier_id
            WHERE {$where}
            GROUP BY o.meal_date, o.meal_type, o.supplier_id, sp.name, i.name, i.category, i.category_name
            ORDER BY o.meal_date ASC, o.meal_type ASC, sp.name ASC, o.supplier_id ASC, i.category ASC, sort_hint ASC, i.name ASC
            SQL, $params)->queryAll();

        return array_map(static fn(array $row): array => [
            'meal_date' => (string) $row['meal_date'],
            'meal_type' => (int) $row['meal_type'],
            'supplier_id' => $row['supplier_id'] === null ? null : (int) $row['supplier_id'],
            'supplier_name' => (string) ($row['supplier_name'] ?? ''),
            'name' => (string) $row['name'],
            'category' => (int) $row['category'],
            'category_name' => (string) $row['category_name'],
            'count' => (int) $row['cnt'],
        ], $rows);
    }

    /**
     * 供应商报数分组合计:每组 ACTIVE 订单数即点餐人数(一人一餐一单,唯一键保证)。
     *
     * @return list<array{meal_date: string, meal_type: int, supplier_id: int|null, supplier_name: string, order_count: int}>
     */
    public function dishGroupTotals(SummaryFilter $filter): array
    {
        [$where, $params] = $this->orderWhere($filter);
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<SQL
            SELECT o.meal_date, o.meal_type, o.supplier_id, sp.name AS supplier_name,
                   COUNT(*) AS order_cnt
            FROM {{%oa_meal_orders}} o
            INNER JOIN {{%oa_users}} u ON u.id = o.user_id
            LEFT JOIN {{%oa_meal_suppliers}} sp ON sp.id = o.supplier_id
            WHERE {$where}
            GROUP BY o.meal_date, o.meal_type, o.supplier_id, sp.name
            ORDER BY o.meal_date ASC, o.meal_type ASC, sp.name ASC, o.supplier_id ASC
            SQL, $params)->queryAll();

        return array_map(static fn(array $row): array => [
            'meal_date' => (string) $row['meal_date'],
            'meal_type' => (int) $row['meal_type'],
            'supplier_id' => $row['supplier_id'] === null ? null : (int) $row['supplier_id'],
            'supplier_name' => (string) ($row['supplier_name'] ?? ''),
            'order_count' => (int) $row['order_cnt'],
        ], $rows);
    }

    /**
     * 发餐明细:一行 = 一人一餐(仅 ACTIVE)。
     *
     * @return list<array{id: int, meal_date: string, meal_type: int, user_id: int, user_name: string, branch: int, supplier_name: string, updated_at: string}>
     */
    public function detailOrders(SummaryFilter $filter): array
    {
        [$where, $params] = $this->orderWhere($filter);
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<SQL
            SELECT o.id, o.meal_date, o.meal_type, o.user_id,
                   COALESCE(NULLIF(u.real_name, ''), u.username) AS user_name, u.branch,
                   sp.name AS supplier_name, o.updated_at
            FROM {{%oa_meal_orders}} o
            INNER JOIN {{%oa_users}} u ON u.id = o.user_id
            LEFT JOIN {{%oa_meal_suppliers}} sp ON sp.id = o.supplier_id
            WHERE {$where}
            ORDER BY o.meal_date ASC, o.meal_type ASC, u.branch ASC, user_name ASC, o.id ASC
            SQL, $params)->queryAll();

        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'meal_date' => (string) $row['meal_date'],
            'meal_type' => (int) $row['meal_type'],
            'user_id' => (int) $row['user_id'],
            'user_name' => (string) $row['user_name'],
            'branch' => (int) $row['branch'],
            'supplier_name' => (string) ($row['supplier_name'] ?? ''),
            'updated_at' => (string) $row['updated_at'],
        ], $rows);
    }

    /**
     * 批量取订单菜品快照名(避免逐单 N+1),按订单 ID 归组,组内按类别与快照顺序排序。
     *
     * @param list<int> $orderIds
     * @return array<int, list<string>>
     */
    public function itemsByOrderIds(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $placeholders = [];
        /** @var array<non-empty-string, mixed> $params */
        $params = [];
        foreach ($orderIds as $index => $orderId) {
            $placeholder = ':order' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $orderId;
        }
        $in = implode(', ', $placeholders);
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<SQL
            SELECT order_id, name
            FROM {{%oa_meal_order_items}}
            WHERE order_id IN ({$in})
            ORDER BY order_id ASC, category ASC, sort_order ASC, id ASC
            SQL, $params)->queryAll();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['order_id']][] = (string) $row['name'];
        }

        return $grouped;
    }

    /**
     * 按人统计:从启用用户出发 LEFT JOIN 订单,0 次的启用用户也有行。
     *
     * 注意:LEFT JOIN 无匹配时 SUM(条件) 为 NULL,必须 COALESCE 兜 0;COUNT(o.id) 天然为 0。
     *
     * @return list<array{user_id: int, user_name: string, branch: int, breakfast_count: int, lunch_count: int, dinner_count: int, total_count: int}>
     */
    public function userCounts(SummaryFilter $filter): array
    {
        $joinConditions = [
            'o.user_id = u.id',
            'o.status = :active',
            'o.meal_date BETWEEN :from AND :to',
        ];
        /** @var array<non-empty-string, mixed> $params */
        $params = [
            ':active' => MealOrder::STATUS_ACTIVE,
            ':from' => $filter->dateFrom,
            ':to' => $filter->dateTo,
            ':enabled' => User::STATUS_ENABLED,
            ':breakfast' => MealOrder::MEAL_BREAKFAST,
            ':lunch' => MealOrder::MEAL_LUNCH,
            ':dinner' => MealOrder::MEAL_DINNER,
        ];
        if ($filter->mealType !== null) {
            $joinConditions[] = 'o.meal_type = :mealType';
            $params[':mealType'] = $filter->mealType;
        }
        $join = implode(' AND ', $joinConditions);
        [$where, $params] = $this->userWhere($filter, ['u.status = :enabled'], $params);
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<SQL
            SELECT u.id AS user_id, COALESCE(NULLIF(u.real_name, ''), u.username) AS user_name, u.branch,
                   COALESCE(SUM(o.meal_type = :breakfast), 0) AS breakfast_count,
                   COALESCE(SUM(o.meal_type = :lunch), 0) AS lunch_count,
                   COALESCE(SUM(o.meal_type = :dinner), 0) AS dinner_count,
                   COUNT(o.id) AS total_count
            FROM {{%oa_users}} u
            LEFT JOIN {{%oa_meal_orders}} o ON {$join}
            WHERE {$where}
            GROUP BY u.id, user_name, u.branch
            ORDER BY u.branch ASC, user_name ASC, u.id ASC
            SQL, $params)->queryAll();

        return array_map(static fn(array $row): array => [
            'user_id' => (int) $row['user_id'],
            'user_name' => (string) $row['user_name'],
            'branch' => (int) $row['branch'],
            'breakfast_count' => (int) $row['breakfast_count'],
            'lunch_count' => (int) $row['lunch_count'],
            'dinner_count' => (int) $row['dinner_count'],
            'total_count' => (int) $row['total_count'],
        ], $rows);
    }

    /**
     * 未点名单:有效餐次(存在 publication_status=1 的发布且未停餐)× 启用用户,剔除已有 ACTIVE 订单的人。
     *
     * 口径对齐既有模块:有效发布 = publication_status=1 且为菜单当前发布版本(PublishedMenuReader);
     * 停餐 = service_status=2,仅统计 service_status=1(MenuRepository)。
     * order_status 为 NULL 表示从未创建订单,非 NULL 时为其非 ACTIVE 状态(供标注催办原因)。
     *
     * @return list<array{meal_date: string, meal_type: int, user_id: int, user_name: string, branch: int, order_status: int|null}>
     */
    public function missingRows(SummaryFilter $filter): array
    {
        $slotConditions = [
            's.meal_date BETWEEN :from AND :to',
            's.service_status = 1',
        ];
        /** @var array<non-empty-string, mixed> $params */
        $params = [
            ':from' => $filter->dateFrom,
            ':to' => $filter->dateTo,
            ':active' => MealOrder::STATUS_ACTIVE,
            ':enabled' => User::STATUS_ENABLED,
        ];
        if ($filter->mealType !== null) {
            $slotConditions[] = 's.meal_type = :mealType';
            $params[':mealType'] = $filter->mealType;
        }
        $slotWhere = implode(' AND ', $slotConditions);
        [$where, $params] = $this->userWhere(
            $filter,
            ['u.status = :enabled', '(o.id IS NULL OR o.status <> :active)'],
            $params,
        );
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<SQL
            SELECT vs.meal_date, vs.meal_type, u.id AS user_id,
                   COALESCE(NULLIF(u.real_name, ''), u.username) AS user_name, u.branch,
                   o.status AS order_status
            FROM (
                SELECT s.meal_date, s.meal_type
                FROM {{%oa_meal_slots}} s
                WHERE {$slotWhere}
                  AND EXISTS (
                      SELECT 1
                      FROM {{%oa_meal_menus}} m
                      INNER JOIN {{%oa_meal_menu_publications}} p
                        ON p.menu_id = m.id
                       AND p.version_no = m.published_version_no
                       AND p.publication_status = 1
                      WHERE m.slot_id = s.id
                  )
            ) vs
            CROSS JOIN {{%oa_users}} u
            LEFT JOIN {{%oa_meal_orders}} o
              ON o.user_id = u.id AND o.meal_date = vs.meal_date AND o.meal_type = vs.meal_type
            WHERE {$where}
            ORDER BY vs.meal_date ASC, vs.meal_type ASC, u.branch ASC, user_name ASC, u.id ASC
            SQL, $params)->queryAll();

        return array_map(static fn(array $row): array => [
            'meal_date' => (string) $row['meal_date'],
            'meal_type' => (int) $row['meal_type'],
            'user_id' => (int) $row['user_id'],
            'user_name' => (string) $row['user_name'],
            'branch' => (int) $row['branch'],
            'order_status' => $row['order_status'] === null ? null : (int) $row['order_status'],
        ], $rows);
    }

    /**
     * dishes/detail 共用的订单口径:仅 ACTIVE + 日期范围 + 可选餐次/部门/姓名关键字。
     *
     * @return array{0: string, 1: array<non-empty-string, mixed>}
     */
    private function orderWhere(SummaryFilter $filter): array
    {
        $conditions = [
            'o.status = :active',
            'o.meal_date BETWEEN :from AND :to',
        ];
        /** @var array<non-empty-string, mixed> $params */
        $params = [
            ':active' => MealOrder::STATUS_ACTIVE,
            ':from' => $filter->dateFrom,
            ':to' => $filter->dateTo,
        ];
        if ($filter->mealType !== null) {
            $conditions[] = 'o.meal_type = :mealType';
            $params[':mealType'] = $filter->mealType;
        }

        return $this->userWhere($filter, $conditions, $params);
    }

    /**
     * 追加用户侧筛选(部门/姓名关键字)并拼接 WHERE 片段。
     *
     * @param list<string> $conditions
     * @param array<non-empty-string, mixed> $params
     * @return array{0: string, 1: array<non-empty-string, mixed>}
     */
    private function userWhere(SummaryFilter $filter, array $conditions, array $params): array
    {
        if ($filter->branch !== null) {
            $conditions[] = 'u.branch = :branch';
            $params[':branch'] = $filter->branch;
        }
        if ($filter->keyword !== '') {
            $conditions[] = "COALESCE(NULLIF(u.real_name, ''), u.username) LIKE :keyword";
            $params[':keyword'] = '%' . $filter->keyword . '%';
        }

        return [implode(' AND ', $conditions), $params];
    }
}
