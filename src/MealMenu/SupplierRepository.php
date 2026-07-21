<?php

declare(strict_types=1);

namespace App\MealMenu;

use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class SupplierRepository
{
    public function __construct(private ConnectionInterface $db) {}

    /** @return list<Supplier> */
    public function all(bool $enabledOnly = false): array
    {
        $where = $enabledOnly ? 'WHERE status = 1' : '';
        /** @var list<array<string,mixed>> $rows */
        $rows = $this->db->createCommand("SELECT * FROM {{%oa_meal_suppliers}} {$where} ORDER BY status DESC, name ASC")->queryAll();

        return array_map(static fn(array $row): Supplier => Supplier::fromRow($row), $rows);
    }

    public function find(int $id): ?Supplier
    {
        /** @var array<string,mixed>|null $row */
        $row = $this->db->createCommand('SELECT * FROM {{%oa_meal_suppliers}} WHERE id = :id', [':id' => $id])->queryOne();

        return $row === null ? null : Supplier::fromRow($row);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM {{%oa_meal_suppliers}} WHERE name = :name';
        $params = [':name' => $name];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :exceptId';
            $params[':exceptId'] = $exceptId;
        }

        $value = $this->db->createCommand($sql, $params)->queryScalar();

        return $value !== false && $value !== null && (int) $value > 0;
    }

    public function insert(string $name, string $note, int $userId): int
    {
        $pks = $this->db->createCommand()->insertReturningPks('{{%oa_meal_suppliers}}', [
            'name' => $name,
            'status' => Supplier::STATUS_ENABLED,
            'note' => $note === '' ? null : $note,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        return (int) ($pks['id'] ?? 0);
    }

    public function update(int $id, string $name, string $note, int $userId): void
    {
        $this->db->createCommand()->update('{{%oa_meal_suppliers}}', [
            'name' => $name,
            'note' => $note === '' ? null : $note,
            'updated_by' => $userId,
        ], ['id' => $id])->execute();
    }

    public function setStatus(int $id, int $status, int $userId): void
    {
        $this->db->createCommand()->update('{{%oa_meal_suppliers}}', [
            'status' => $status,
            'updated_by' => $userId,
        ], ['id' => $id])->execute();
    }
}
