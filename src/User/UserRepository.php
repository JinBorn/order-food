<?php

declare(strict_types=1);

namespace App\User;

use Yiisoft\Db\Connection\ConnectionInterface;

use function array_map;

/**
 * 用户数据访问层（基于 yiisoft/db 查询构建器）。
 *
 * 只负责 oa_users 表的读写，不含业务规则；业务规则位于 {@see UserService}/{@see AuthService}。
 */
final readonly class UserRepository
{
    private const TABLE = '{{%oa_users}}';

    public function __construct(
        private ConnectionInterface $db,
    ) {}

    public function findById(int $id): ?User
    {
        /** @var array<string, mixed>|null $row */
        $row = $this->db->createQuery()
            ->from(self::TABLE)
            ->where(['id' => $id])
            ->one();

        return $row === null ? null : User::fromRow($row);
    }

    public function findByUsername(string $username): ?User
    {
        /** @var array<string, mixed>|null $row */
        $row = $this->db->createQuery()
            ->from(self::TABLE)
            ->where(['username' => $username])
            ->one();

        return $row === null ? null : User::fromRow($row);
    }

    public function usernameExists(string $username): bool
    {
        return $this->db->createQuery()
            ->from(self::TABLE)
            ->where(['username' => $username])
            ->exists();
    }

    /**
     * 分页 + 条件查询。
     *
     * @return array{items: list<User>, total: int}
     */
    public function paginate(UserFilter $filter): array
    {
        $total = (int) $this->applyFilter($filter)->count();

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->applyFilter($filter)
            ->orderBy(['id' => SORT_DESC])
            ->limit($filter->pageSize)
            ->offset(($filter->page - 1) * $filter->pageSize)
            ->all();

        return [
            'items' => array_map(static fn(array $row): User => User::fromRow($row), $rows),
            'total' => $total,
        ];
    }

    /**
     * 新增用户，返回新用户 ID。
     *
     * @param array<string, mixed> $attributes
     */
    public function insert(array $attributes): int
    {
        $pks = $this->db->createCommand()->insertReturningPks(self::TABLE, $attributes);

        return (int) ($pks['id'] ?? 0);
    }

    /**
     * 按主键更新指定字段。
     *
     * @param array<string, mixed> $attributes
     */
    public function update(int $id, array $attributes): void
    {
        $this->db->createCommand()
            ->update(self::TABLE, $attributes, ['id' => $id])
            ->execute();
    }

    /**
     * 构建带筛选条件的查询（branch/status 支持 0 值，null 表示不筛选；keyword 模糊匹配用户名/姓名）。
     */
    private function applyFilter(UserFilter $filter): \Yiisoft\Db\Query\QueryInterface
    {
        $query = $this->db->createQuery()
            ->from(self::TABLE)
            ->andFilterWhere([
                'branch' => $filter->branch,
                'status' => $filter->status,
            ]);

        if ($filter->keyword !== '') {
            $query->andWhere([
                'or',
                ['like', 'username', $filter->keyword],
                ['like', 'real_name', $filter->keyword],
            ]);
        }

        return $query;
    }
}
