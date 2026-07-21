<?php

declare(strict_types=1);

namespace App\Tests\Unit\User;

use App\User\AuthService;
use App\User\UserRepository;
use PHPUnit\Framework\TestCase;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Session\SessionInterface;

final class AuthServiceTest extends TestCase
{
    public function testPasswordHashUsesPerUserAuthKey(): void
    {
        $auth = $this->authService();

        self::assertNotSame(
            $auth->hashPassword('password', 'salt-a'),
            $auth->hashPassword('password', 'salt-b'),
        );
    }

    public function testPasswordVerificationMatchesLegacySaltedMd5Rule(): void
    {
        $auth = $this->authService();
        $hash = md5('legacy-key' . 'correct-password');

        self::assertTrue($auth->verifyPassword('correct-password', 'legacy-key', $hash));
        self::assertFalse($auth->verifyPassword('wrong-password', 'legacy-key', $hash));
    }

    private function authService(): AuthService
    {
        $repository = new UserRepository($this->createStub(ConnectionInterface::class));

        return new AuthService($repository, $this->createStub(SessionInterface::class));
    }
}
