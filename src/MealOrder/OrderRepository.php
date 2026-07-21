<?php

declare(strict_types=1);

namespace App\MealOrder;

use Yiisoft\Db\Connection\ConnectionInterface;

use function json_decode;
use function json_encode;

final readonly class OrderRepository
{
    public function __construct(private ConnectionInterface $db) {}

    /** @return array<string, mixed>|null */
    public function findForUserMeal(int $userId, string $date, int $mealType, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $row = $this->db->createCommand(
            'SELECT * FROM {{%oa_meal_orders}} WHERE user_id = :user AND meal_date = :date AND meal_type = :mealType' . $lock,
            [':user' => $userId, ':date' => $date, ':mealType' => $mealType],
        )->queryOne();

        return $row === null ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $row = $this->db->createCommand(
            'SELECT * FROM {{%oa_meal_orders}} WHERE id = :id' . $lock,
            [':id' => $id],
        )->queryOne();

        return $row === null ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function forUserRange(int $userId, string $from, string $to): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<'SQL'
            SELECT o.*, r.snapshot_json
            FROM {{%oa_meal_orders}} o
            LEFT JOIN {{%oa_meal_order_revisions}} r
              ON r.order_id = o.id AND r.revision_no = o.revision_no
            WHERE o.user_id = :user AND o.meal_date BETWEEN :from AND :to
            ORDER BY o.meal_date ASC, o.meal_type ASC
            SQL, [':user' => $userId, ':from' => $from, ':to' => $to])->queryAll();

        foreach ($rows as &$row) {
            $row['items'] = $this->items((int) $row['id']);
            $row['revision_snapshot'] = $this->decodeSnapshot($row['snapshot_json'] ?? null);
            unset($row['snapshot_json']);
        }
        unset($row);

        return $rows;
    }

    /** @param array<string, mixed> $attributes */
    public function insert(array $attributes): int
    {
        $pks = $this->db->createCommand()->insertReturningPks('{{%oa_meal_orders}}', $attributes);

        return (int) ($pks['id'] ?? 0);
    }

    /** @param array<string, mixed> $attributes */
    public function updateOptimistic(int $id, int $expectedRevision, array $attributes): bool
    {
        return $this->db->createCommand()->update(
            '{{%oa_meal_orders}}',
            $attributes,
            ['id' => $id, 'revision_no' => $expectedRevision],
        )->execute() === 1;
    }

    /** @param list<array{item_id:int,name:string,category:int,category_name:string,note?:string,image_url?:?string,sort_order:int}> $items */
    public function replaceItems(int $orderId, array $items): void
    {
        $this->db->createCommand()->delete('{{%oa_meal_order_items}}', ['order_id' => $orderId])->execute();
        foreach ($items as $item) {
            $this->db->createCommand()->insert('{{%oa_meal_order_items}}', [
                'order_id' => $orderId,
                'publication_item_id' => $item['item_id'],
                'name' => $item['name'],
                'category' => $item['category'],
                'category_name' => $item['category_name'],
                'sort_order' => $item['sort_order'],
            ])->execute();
        }
    }

    /** @return list<array<string, mixed>> */
    public function items(int $orderId): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<'SQL'
            SELECT publication_item_id AS item_id, name, category, category_name, sort_order
            FROM {{%oa_meal_order_items}}
            WHERE order_id = :orderId
            ORDER BY category ASC, sort_order ASC, id ASC
            SQL, [':orderId' => $orderId])->queryAll();

        foreach ($rows as &$row) {
            $row['item_id'] = (int) $row['item_id'];
            $row['category'] = (int) $row['category'];
            $row['sort_order'] = (int) $row['sort_order'];
        }
        unset($row);

        return $rows;
    }

    /** @param array<string, mixed> $snapshot */
    public function appendRevision(
        int $orderId,
        int $revisionNo,
        int $action,
        int $status,
        ?int $publicationId,
        array $snapshot,
        ?int $actorUserId,
    ): void {
        $this->db->createCommand()->insert('{{%oa_meal_order_revisions}}', [
            'order_id' => $orderId,
            'revision_no' => $revisionNo,
            'action' => $action,
            'status' => $status,
            'publication_id' => $publicationId,
            'snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'actor_user_id' => $actorUserId,
            'created_at' => date('Y-m-d H:i:s'),
        ])->execute();
    }

    /** @return array<string, mixed>|null */
    public function latestRevisionSnapshot(int $orderId): ?array
    {
        $raw = $this->db->createCommand(
            'SELECT snapshot_json FROM {{%oa_meal_order_revisions}} WHERE order_id = :id ORDER BY revision_no DESC LIMIT 1',
            [':id' => $orderId],
        )->queryScalar();

        return $this->decodeSnapshot($raw);
    }

    /** @return array{items:list<array<string,mixed>>,total:int,page:int,page_size:int,supplier_options:list<array{id:int,name:string}>} */
    public function list(OrderFilter $filter): array
    {
        [$where, $params] = $this->where($filter);
        $total = (int) $this->db->createCommand(
            'SELECT COUNT(*) FROM {{%oa_meal_orders}} o INNER JOIN {{%oa_users}} u ON u.id = o.user_id WHERE ' . $where,
            $params,
        )->queryScalar();
        $offset = ($filter->page - 1) * $filter->pageSize;
        $params[':limit'] = $filter->pageSize;
        $params[':offset'] = $offset;
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<SQL
            SELECT o.*, COALESCE(NULLIF(u.real_name, ''), u.username) AS user_name,
                   u.branch, r.snapshot_json
            FROM {{%oa_meal_orders}} o
            INNER JOIN {{%oa_users}} u ON u.id = o.user_id
            LEFT JOIN {{%oa_meal_order_revisions}} r
              ON r.order_id = o.id AND r.revision_no = o.revision_no
            WHERE {$where}
            ORDER BY o.meal_date DESC, o.meal_type ASC, o.updated_at DESC, o.id DESC
            LIMIT :limit OFFSET :offset
            SQL, $params)->queryAll();

        foreach ($rows as &$row) {
            $snapshot = $this->decodeSnapshot($row['snapshot_json'] ?? null) ?? [];
            $menuValue = $snapshot['menu'] ?? null;
            /** @var array<string, mixed> $menu */
            $menu = is_array($menuValue) && !array_is_list($menuValue) ? $menuValue : [];
            $supplierValue = $menu['supplier'] ?? null;
            /** @var array<string, mixed> $supplier */
            $supplier = is_array($supplierValue) && !array_is_list($supplierValue) ? $supplierValue : [];
            $row = [
                'id' => (int) $row['id'],
                'user_id' => (int) $row['user_id'],
                'user_name' => (string) $row['user_name'],
                'branch' => (int) $row['branch'],
                'meal_date' => (string) $row['meal_date'],
                'meal_type' => (int) $row['meal_type'],
                'meal_type_name' => MealOrder::mealTypeName((int) $row['meal_type']),
                'supplier_id' => $row['supplier_id'] === null ? null : (int) $row['supplier_id'],
                'supplier_name' => (string) ($supplier['name'] ?? ''),
                'status' => (int) $row['status'],
                'status_name' => MealOrder::statusName((int) $row['status']),
                'revision_no' => (int) $row['revision_no'],
                'items' => $this->items((int) $row['id']),
                'updated_at' => (string) $row['updated_at'],
            ];
        }
        unset($row);

        return [
            'items' => $rows,
            'total' => $total,
            'page' => $filter->page,
            'page_size' => $filter->pageSize,
            'supplier_options' => $this->supplierOptions(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function revisions(int $orderId): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<'SQL'
            SELECT revision_no, action, status, publication_id, snapshot_json, actor_user_id, created_at
            FROM {{%oa_meal_order_revisions}}
            WHERE order_id = :id
            ORDER BY revision_no DESC
            SQL, [':id' => $orderId])->queryAll();
        foreach ($rows as &$row) {
            $row['revision_no'] = (int) $row['revision_no'];
            $row['action'] = (int) $row['action'];
            $row['action_name'] = OrderRevision::actionName($row['action']);
            $row['status'] = (int) $row['status'];
            $row['status_name'] = MealOrder::statusName($row['status']);
            $row['publication_id'] = $row['publication_id'] === null ? null : (int) $row['publication_id'];
            $row['actor_user_id'] = $row['actor_user_id'] === null ? null : (int) $row['actor_user_id'];
            $row['snapshot'] = $this->decodeSnapshot($row['snapshot_json'] ?? null) ?? [];
            unset($row['snapshot_json']);
        }
        unset($row);

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function activeByPublication(int $publicationId): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(
            'SELECT * FROM {{%oa_meal_orders}} WHERE publication_id = :publication AND status = :status FOR UPDATE',
            [':publication' => $publicationId, ':status' => MealOrder::STATUS_ACTIVE],
        )->queryAll();

        return $rows;
    }

    /** @return list<array{id:int,name:string}> */
    private function supplierOptions(): array
    {
        /** @var list<array{id:mixed,name:mixed}> $rows */
        $rows = $this->db->createCommand(
            'SELECT id, name FROM {{%oa_meal_suppliers}} ORDER BY name ASC, id ASC',
        )->queryAll();

        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
        ], $rows);
    }

    /** @return array{0:string,1:array<non-empty-string,mixed>} */
    private function where(OrderFilter $filter): array
    {
        // 查看权限由当前登录用户的 AuthMiddleware 保证；历史订单不得因下单人后来被禁用而消失。
        $conditions = ['1 = 1'];
        /** @var array<non-empty-string, mixed> $params */
        $params = [];
        if ($filter->keyword !== '') {
            $conditions[] = "COALESCE(NULLIF(u.real_name, ''), u.username) LIKE :keyword";
            $params[':keyword'] = '%' . $filter->keyword . '%';
        }
        if ($filter->branch !== null) {
            $conditions[] = 'u.branch = :branch';
            $params[':branch'] = $filter->branch;
        }
        if ($filter->mealType !== null) {
            $conditions[] = 'o.meal_type = :mealType';
            $params[':mealType'] = $filter->mealType;
        }
        if ($filter->supplierId !== null) {
            $conditions[] = 'o.supplier_id = :supplierId';
            $params[':supplierId'] = $filter->supplierId;
        }
        if ($filter->status !== null) {
            $conditions[] = 'o.status = :status';
            $params[':status'] = $filter->status;
        }
        if ($filter->userId !== null) {
            $conditions[] = 'o.user_id = :userId';
            $params[':userId'] = $filter->userId;
        }
        if ($filter->from !== null) {
            $conditions[] = 'o.meal_date >= :from';
            $params[':from'] = $filter->from;
        }
        if ($filter->to !== null) {
            $conditions[] = 'o.meal_date <= :to';
            $params[':to'] = $filter->to;
        }

        return [implode(' AND ', $conditions), $params];
    }

    /** @return array<string, mixed>|null */
    private function decodeSnapshot(mixed $raw): ?array
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            return null;
        }
        /** @var array<string, mixed> $decoded */

        return $decoded;
    }
}
