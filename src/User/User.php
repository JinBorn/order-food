<?php

declare(strict_types=1);

namespace App\User;

/**
 * 用户实体（对应 oa_users 表）。
 *
 * 说明：
 *  - password 为 MD5 存储，规则沿用旧系统：md5(auth_key . password)，auth_key 为每用户盐。
 *  - branch 既是部门也是权限依据（branch=1 技术部为管理员）。
 *  - is_admin 为本系统新增字段，可按用户单独授予管理权限。
 */
final class User
{
    /** 部门映射（与旧系统一致）。 */
    public const BRANCH = [
        1 => '技术',
        2 => '行政人事财务',
        3 => '市场',
        4 => '美术',
        5 => '客服',
        6 => '运营',
        8 => '直播',
    ];

    /** 账号状态映射。 */
    public const STATUS = [
        0 => '禁用',
        1 => '启用',
    ];

    public const STATUS_DISABLED = 0;
    public const STATUS_ENABLED = 1;

    /** 拥有管理权限的部门编码（技术部）。 */
    public const ADMIN_BRANCH = 1;

    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $realName,
        public readonly string $password,
        public readonly string $authKey,
        public readonly int $branch,
        public readonly int $status,
        public readonly int $isAdmin,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = '',
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            username: (string) $row['username'],
            realName: (string) ($row['real_name'] ?? ''),
            password: (string) ($row['password'] ?? ''),
            authKey: (string) ($row['auth_key'] ?? ''),
            branch: (int) ($row['branch'] ?? 0),
            status: (int) ($row['status'] ?? 0),
            isAdmin: (int) ($row['is_admin'] ?? 0),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
        );
    }

    public function isEnabled(): bool
    {
        return $this->status === self::STATUS_ENABLED;
    }

    /**
     * 是否管理员：技术部整体授权，或被单独标记为管理员。
     */
    public function isAdministrator(): bool
    {
        return $this->branch === self::ADMIN_BRANCH || $this->isAdmin === 1;
    }

    public function branchName(): string
    {
        return self::BRANCH[$this->branch] ?? '未知';
    }

    public function statusName(): string
    {
        return self::STATUS[$this->status] ?? '未知';
    }

    /**
     * 转为对外输出的安全数组（绝不包含 password/auth_key 等敏感字段）。
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'real_name' => $this->realName,
            'branch' => $this->branch,
            'branch_name' => $this->branchName(),
            'status' => $this->status,
            'status_name' => $this->statusName(),
            'is_admin' => $this->isAdmin,
            'is_administrator' => $this->isAdministrator(),
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
