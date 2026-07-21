<?php

declare(strict_types=1);

namespace App\MealOrder;

use App\MealMenu\PublicationSnapshot;
use App\Shared\Exception\NotFoundException;
use App\Shared\Exception\ValidationException;
use Yiisoft\Db\Connection\ConnectionInterface;

use function json_decode;

final readonly class PublishedMenuReader
{
    public function __construct(private ConnectionInterface $db) {}

    /** @return array<string, mixed> */
    public function current(int $publicationId): array
    {
        $row = $this->db->createCommand(<<<'SQL'
            SELECT p.id AS publication_id, p.version_no, p.snapshot_json, p.is_emergency, p.published_at
            FROM {{%oa_meal_menu_publications}} p
            INNER JOIN {{%oa_meal_menus}} m
              ON m.id = p.menu_id AND m.published_version_no = p.version_no
            WHERE p.id = :id AND p.publication_status = 1
            SQL, [':id' => $publicationId])->queryOne();

        if ($row === null) {
            throw new NotFoundException('已发布菜单不存在或已失效');
        }

        return $this->decode($row);
    }

    /** @return array<string, mixed> */
    public function any(int $publicationId): array
    {
        $row = $this->db->createCommand(
            'SELECT id AS publication_id, version_no, snapshot_json, is_emergency, published_at, publication_status FROM {{%oa_meal_menu_publications}} WHERE id = :id',
            [':id' => $publicationId],
        )->queryOne();
        if ($row === null) {
            throw new NotFoundException('菜单发布快照不存在');
        }

        return $this->decode($row);
    }

    /** @return list<array<string, mixed>> */
    public function range(string $from, string $to): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->db->createCommand(<<<'SQL'
            SELECT p.id AS publication_id, p.version_no, p.snapshot_json, p.is_emergency, p.published_at
            FROM {{%oa_meal_menu_publications}} p
            INNER JOIN {{%oa_meal_menus}} m
              ON m.id = p.menu_id AND m.published_version_no = p.version_no
            INNER JOIN {{%oa_meal_slots}} s ON s.id = m.slot_id
            WHERE p.publication_status = 1 AND s.meal_date BETWEEN :from AND :to
            ORDER BY s.meal_date ASC, s.meal_type ASC, p.id ASC
            SQL, [':from' => $from, ':to' => $to])->queryAll();

        return array_map(fn(array $row): array => $this->decode($row), $rows);
    }

    /** @param array<string, mixed> $row */
    /** @return array<string, mixed> */
    private function decode(array $row): array
    {
        $snapshot = json_decode((string) ($row['snapshot_json'] ?? ''), true);
        if (!is_array($snapshot) || array_is_list($snapshot)) {
            throw new ValidationException('菜单发布快照损坏');
        }
        /** @var array<string, mixed> $snapshot */

        $snapshot = PublicationSnapshot::withStableItemIds($snapshot, (int) $row['publication_id']);

        return $snapshot + [
            'publication_id' => (int) $row['publication_id'],
            'version_no' => (int) $row['version_no'],
            'is_emergency' => (int) ($row['is_emergency'] ?? 0) === 1,
            'published_at' => (string) ($row['published_at'] ?? ''),
            'publication_status' => isset($row['publication_status']) ? (int) $row['publication_status'] : 1,
        ];
    }
}
