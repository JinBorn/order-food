<?php

declare(strict_types=1);

namespace App\Tests\Unit\User;

use App\User\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testTechnicalBranchHasAdministratorPermission(): void
    {
        $user = $this->user(branch: User::ADMIN_BRANCH, isAdmin: 0);

        self::assertTrue($user->isAdministrator());
    }

    public function testExplicitAdministratorFlagGrantsPermission(): void
    {
        $user = $this->user(branch: 2, isAdmin: 1);

        self::assertTrue($user->isAdministrator());
    }

    public function testPublicArrayDoesNotExposeAuthenticationSecrets(): void
    {
        $data = $this->user(branch: 2, isAdmin: 0)->toArray();

        self::assertArrayNotHasKey('password', $data);
        self::assertArrayNotHasKey('auth_key', $data);
        self::assertFalse($data['is_administrator']);
        self::assertSame('行政人事财务', $data['branch_name']);
    }

    private function user(int $branch, int $isAdmin): User
    {
        return new User(
            id: 1,
            username: 'tester',
            realName: '测试用户',
            password: 'secret-hash',
            authKey: 'secret-salt',
            branch: $branch,
            status: User::STATUS_ENABLED,
            isAdmin: $isAdmin,
        );
    }
}
