<?php

declare(strict_types=1);

namespace App\MealMenu;

use DateTimeImmutable;
use Yiisoft\Db\Connection\ConnectionInterface;

use function json_encode;

final readonly class MenuRepository
{
    public function __construct(private ConnectionInterface $db) {}

    /** @return array<string,mixed>|null */
    public function find(int $id, bool $forUpdate = false): ?array
    {
        $sql = <<<'SQL'
            SELECT m.*, s.meal_date, s.meal_type, s.service_status,
                   p.publication_status AS live_status, p.id AS live_publication_id,
                   p.version_no AS live_version_no, p.snapshot_json AS live_snapshot,
                   sp.name AS supplier_name, sp.status AS supplier_status
            FROM {{%oa_meal_menus}} m
            INNER JOIN {{%oa_meal_slots}} s ON s.id = m.slot_id
            INNER JOIN {{%oa_meal_suppliers}} sp ON sp.id = m.supplier_id
            LEFT JOIN {{%oa_meal_menu_publications}} p
              ON p.menu_id = m.id AND p.version_no = m.published_version_no
            WHERE m.id = :id
            SQL;
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $row = $this->db->createCommand($sql, [':id' => $id])->queryOne();

        if ($row === null) {
            return null;
        }

        $row['items'] = $this->items($id);

        return $row;
    }

    /** @return array<string,mixed>|null */
    public function findBySlotSupplier(string $date, int $mealType, int $supplierId): ?array
    {
        $row = $this->db->createCommand(<<<'SQL'
            SELECT m.*, s.meal_date, s.meal_type, s.service_status,
                   sp.name AS supplier_name, sp.status AS supplier_status
            FROM {{%oa_meal_menus}} m
            INNER JOIN {{%oa_meal_slots}} s ON s.id = m.slot_id
            INNER JOIN {{%oa_meal_suppliers}} sp ON sp.id = m.supplier_id
            WHERE s.meal_date = :date AND s.meal_type = :mealType AND m.supplier_id = :supplierId
            SQL, [':date' => $date, ':mealType' => $mealType, ':supplierId' => $supplierId])->queryOne();

        if ($row === null) {
            return null;
        }

        $row['items'] = $this->items((int) $row['id']);

        return $row;
    }

    /** @return list<array<string,mixed>> */
    public function week(string $start, string $end): array
    {
        /** @var list<array<string,mixed>> $rows */
        $rows = $this->db->createCommand(<<<'SQL'
            SELECT s.id AS slot_id, s.meal_date, s.meal_type, s.service_status,
                   s.no_service_confirmed_by, s.no_service_confirmed_at,
                   m.id AS menu_id, m.supplier_id, m.rule_type, m.choose_count,
                   m.meat_count, m.veg_count, m.deadline_override_at,
                   m.draft_revision, m.published_version_no,
                   sp.name AS supplier_name, sp.status AS supplier_status,
                   p.publication_status AS live_status, p.id AS live_publication_id,
                   p.version_no AS live_version_no, p.snapshot_json AS live_snapshot
            FROM {{%oa_meal_slots}} s
            LEFT JOIN {{%oa_meal_menus}} m ON m.slot_id = s.id
            LEFT JOIN {{%oa_meal_suppliers}} sp ON sp.id = m.supplier_id
            LEFT JOIN {{%oa_meal_menu_publications}} p
              ON p.menu_id = m.id AND p.version_no = m.published_version_no
            WHERE s.meal_date BETWEEN :start AND :end
            ORDER BY s.meal_date ASC, s.meal_type ASC, sp.name ASC
            SQL, [':start' => $start, ':end' => $end])->queryAll();

        $itemsByMenu = [];
        foreach ($rows as $row) {
            if ($row['menu_id'] !== null) {
                $menuId = (int) $row['menu_id'];
                $itemsByMenu[$menuId] ??= $this->items($menuId);
            }
        }

        foreach ($rows as &$row) {
            $row['items'] = $row['menu_id'] === null ? [] : ($itemsByMenu[(int) $row['menu_id']] ?? []);
        }
        unset($row);

        return $rows;
    }

    public function ensureSlot(string $date, int $mealType, int $userId): int
    {
        $existing = $this->db->createCommand(
            'SELECT id FROM {{%oa_meal_slots}} WHERE meal_date = :date AND meal_type = :mealType',
            [':date' => $date, ':mealType' => $mealType],
        )->queryScalar();
        if ($existing !== null && $existing !== false && (int) $existing > 0) {
            return (int) $existing;
        }

        $pks = $this->db->createCommand()->insertReturningPks('{{%oa_meal_slots}}', [
            'meal_date' => $date,
            'meal_type' => $mealType,
            'service_status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) ($pks['id'] ?? 0);
    }

    public function setNoService(int $slotId, int $userId): void
    {
        $this->db->createCommand()->update('{{%oa_meal_slots}}', [
            'service_status' => 2,
            'no_service_confirmed_by' => $userId,
            'no_service_confirmed_at' => date('Y-m-d H:i:s'),
        ], ['id' => $slotId])->execute();
    }

    public function setServing(int $slotId): void
    {
        $this->db->createCommand()->update('{{%oa_meal_slots}}', [
            'service_status' => 1,
            'no_service_confirmed_by' => null,
            'no_service_confirmed_at' => null,
        ], ['id' => $slotId])->execute();
    }

    public function upsertMenu(
        int $slotId,
        int $supplierId,
        MenuRule $rule,
        ?string $deadlineOverride,
        int $userId,
        ?int $expectedRevision,
    ): int {
        $existing = $this->db->createCommand(
            'SELECT id, draft_revision FROM {{%oa_meal_menus}} WHERE slot_id = :slot AND supplier_id = :supplier',
            [':slot' => $slotId, ':supplier' => $supplierId],
        )->queryOne();
        $attributes = [
            'rule_type' => $rule->type,
            'choose_count' => $rule->chooseCount,
            'meat_count' => $rule->meatCount,
            'veg_count' => $rule->vegetableCount,
            'main_count' => $rule->mainCount,
            'deadline_override_at' => $deadlineOverride ?: null,
            'updated_by' => $userId,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($existing !== null) {
            $currentRevision = (int) $existing['draft_revision'];
            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new \RuntimeException('菜单已被其他人修改，请刷新后重试');
            }
            $attributes['draft_revision'] = $currentRevision + 1;
            $this->db->createCommand()->update('{{%oa_meal_menus}}', $attributes, ['id' => (int) $existing['id']])->execute();
            return (int) $existing['id'];
        }

        $attributes += [
            'slot_id' => $slotId,
            'supplier_id' => $supplierId,
            'draft_revision' => 1,
            'created_by' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $pks = $this->db->createCommand()->insertReturningPks('{{%oa_meal_menus}}', $attributes);

        return (int) ($pks['id'] ?? 0);
    }

    /** @param list<array{name:string,category:int,item_id?:int,note?:string,image_url?:string,sort_order?:int}> $items */
    public function replaceItems(int $menuId, array $items): void
    {
        $this->db->createCommand()->delete('{{%oa_meal_menu_items}}', ['menu_id' => $menuId])->execute();
        foreach ($items as $index => $item) {
            $this->db->createCommand()->insert('{{%oa_meal_menu_items}}', [
                'menu_id' => $menuId,
                'name' => $item['name'],
                'category' => $item['category'],
                'note' => ($item['note'] ?? '') === '' ? null : ($item['note'] ?? null),
                'image_url' => ($item['image_url'] ?? '') === '' ? null : ($item['image_url'] ?? null),
                'sort_order' => $item['sort_order'] ?? $index,
            ])->execute();
        }
    }

    /** @return list<array<string,mixed>> */
    public function items(int $menuId): array
    {
        /** @var list<array<string,mixed>> $rows */
        $rows = $this->db->createCommand(
            'SELECT id, name, category, note, image_url, sort_order FROM {{%oa_meal_menu_items}} WHERE menu_id = :id ORDER BY category ASC, sort_order ASC, id ASC',
            [':id' => $menuId],
        )->queryAll();

        return $rows;
    }

    public function nextVersion(int $menuId): int
    {
        return ((int) ($this->db->createCommand(
            'SELECT COALESCE(MAX(version_no), 0) FROM {{%oa_meal_menu_publications}} WHERE menu_id = :id',
            [':id' => $menuId],
        )->queryScalar())) + 1;
    }

    public function publish(int $menuId, int $version, array $snapshot, bool $emergency, ?string $reason, int $userId, DateTimeImmutable $now): int
    {
        $currentVersion = $this->db->createCommand('SELECT published_version_no FROM {{%oa_meal_menus}} WHERE id = :id', [':id' => $menuId])->queryScalar();
        if ($currentVersion !== false && $currentVersion !== null) {
            $this->endPublication($menuId, (int) $currentVersion, 3, $userId, '閺傛壆澧楅張顒€褰傜敮');
        }
        $pks = $this->db->createCommand()->insertReturningPks('{{%oa_meal_menu_publications}}', [
            'menu_id' => $menuId,
            'version_no' => $version,
            'publication_status' => 1,
            'snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'is_emergency' => $emergency ? 1 : 0,
            'change_reason' => $reason ?: null,
            'published_by' => $userId,
            'published_at' => $now->format('Y-m-d H:i:s'),
        ]);
        $publicationId = (int) ($pks['id'] ?? 0);
        $this->db->createCommand()->update('{{%oa_meal_menus}}', [
            'published_version_no' => $version,
            'updated_by' => $userId,
            'updated_at' => $now->format('Y-m-d H:i:s'),
        ], ['id' => $menuId])->execute();

        return $publicationId;
    }

    public function endPublication(int $menuId, int $version, int $status, int $userId, string $reason = ''): void
    {
        $this->db->createCommand()->update('{{%oa_meal_menu_publications}}', [
            'publication_status' => $status,
            'ended_by' => $userId,
            'ended_at' => date('Y-m-d H:i:s'),
            'change_reason' => $reason === '' ? null : $reason,
        ], ['menu_id' => $menuId, 'version_no' => $version])->execute();
    }

    public function clearPublishedVersion(int $menuId, int $userId): void
    {
        $this->db->createCommand()->update('{{%oa_meal_menus}}', [
            'published_version_no' => null,
            'updated_by' => $userId,
        ], ['id' => $menuId])->execute();
    }

    /** @return list<array<string,mixed>> */
    public function publishedRange(string $from, string $to): array
    {
        /** @var list<array<string,mixed>> $rows */
        $rows = $this->db->createCommand(<<<'SQL'
            SELECT p.id AS publication_id, p.version_no, p.snapshot_json,
                   p.is_emergency, p.published_at, s.meal_date, s.meal_type
            FROM {{%oa_meal_menus}} m
            INNER JOIN {{%oa_meal_slots}} s ON s.id = m.slot_id
            INNER JOIN {{%oa_meal_menu_publications}} p
              ON p.menu_id = m.id AND p.version_no = m.published_version_no
            WHERE s.meal_date BETWEEN :from AND :to AND p.publication_status = 1
            ORDER BY s.meal_date ASC, s.meal_type ASC, p.id ASC
            SQL, [':from' => $from, ':to' => $to])->queryAll();

        return $rows;
    }

    /** @return array<string,mixed>|null */

    public function delete(int $menuId): void
    {
        $this->db->createCommand()->delete('{{%oa_meal_menu_items}}', ['menu_id' => $menuId])->execute();
        $this->db->createCommand()->delete('{{%oa_meal_menus}}', ['id' => $menuId])->execute();
    }

    public function latestPublication(int $menuId): ?array
    {
        $row = $this->db->createCommand(
            'SELECT * FROM {{%oa_meal_menu_publications}} WHERE menu_id = :id ORDER BY version_no DESC LIMIT 1',
            [':id' => $menuId],
        )->queryOne();

        return $row === null ? null : $row;
    }
}
