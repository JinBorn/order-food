<?php

declare(strict_types=1);

namespace App\User;

use App\Shared\Exception\BusinessException;
use App\Shared\Exception\NotFoundException;
use App\Shared\Exception\ValidationException;

use function array_key_exists;
use function in_array;

/**
 * 用户管理服务（管理员 CRUD + 员工自助改密码）。
 *
 * 承载全部业务规则：唯一性校验、状态默认值、密码哈希、旧密码校验等。
 * Action 只做取值与调用，不在此层之外写业务判断（见 CLAUDE.md 分层约定）。
 */
final readonly class UserService
{
    public function __construct(
        private UserRepository $users,
        private AuthService $auth,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pageSize: int}
     */
    public function list(UserFilter $filter): array
    {
        $result = $this->users->paginate($filter);

        return [
            'items' => array_map(static fn(User $u): array => $u->toArray(), $result['items']),
            'total' => $result['total'],
            'page' => $filter->page,
            'pageSize' => $filter->pageSize,
        ];
    }

    public function get(int $id): User
    {
        $user = $this->users->findById($id);
        if ($user === null) {
            throw new NotFoundException('用户不存在');
        }

        return $user;
    }

    /**
     * 创建用户。状态默认启用（旧表列默认 0=禁用，必须显式写 1）。
     */
    public function create(string $username, string $realName, int $branch, string $password): User
    {
        $this->assertBranch($branch);
        $this->assertPasswordStrength($password);

        if ($this->users->usernameExists($username)) {
            throw new BusinessException('用户名已存在');
        }

        $now = date('Y-m-d H:i:s');
        $authKey = $this->auth->generateAuthKey();
        $id = $this->users->insert([
            'username' => $username,
            'real_name' => $realName,
            'password' => $this->auth->hashPassword($password, $authKey),
            'auth_key' => $authKey,
            'access_token' => '',
            'branch' => $branch,
            'status' => User::STATUS_ENABLED,
            'is_admin' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->get($id);
    }

    public function update(int $id, string $realName, int $branch): User
    {
        $this->assertBranch($branch);
        $this->get($id);

        $this->users->update($id, [
            'real_name' => $realName,
            'branch' => $branch,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->get($id);
    }

    public function setStatus(int $id, int $status): User
    {
        if (!array_key_exists($status, User::STATUS)) {
            throw new ValidationException('状态值不合法');
        }
        $this->get($id);

        $this->users->update($id, [
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->get($id);
    }

    public function resetPassword(int $id, string $newPassword): void
    {
        $this->assertPasswordStrength($newPassword);
        $user = $this->get($id);

        $this->users->update($id, [
            'password' => $this->auth->hashPassword($newPassword, $user->authKey),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function setAdmin(int $id, int $isAdmin): User
    {
        if (!in_array($isAdmin, [0, 1], true)) {
            throw new ValidationException('管理员标记不合法');
        }
        $this->get($id);

        $this->users->update($id, [
            'is_admin' => $isAdmin,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->get($id);
    }

    /**
     * 员工自助修改密码：先校验旧密码。
     */
    public function changeOwnPassword(User $current, string $oldPassword, string $newPassword): void
    {
        if (!$this->auth->verifyPassword($oldPassword, $current->authKey, $current->password)) {
            throw new BusinessException('原密码不正确');
        }
        $this->assertPasswordStrength($newPassword);

        if ($this->auth->verifyPassword($newPassword, $current->authKey, $current->password)) {
            throw new BusinessException('新密码不能与原密码相同');
        }

        $this->users->update($current->id, [
            'password' => $this->auth->hashPassword($newPassword, $current->authKey),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function assertBranch(int $branch): void
    {
        if (!array_key_exists($branch, User::BRANCH)) {
            throw new ValidationException('部门不合法');
        }
    }

    private function assertPasswordStrength(string $password): void
    {
        if (mb_strlen($password) < 6) {
            throw new ValidationException('密码长度不能少于 6 位', ['password' => '密码长度不能少于 6 位']);
        }
    }
}
