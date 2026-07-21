<?php

declare(strict_types=1);

namespace App\Tests\Unit\User;

use App\Shared\Exception\ValidationException;
use App\User\AuthService;
use App\User\UserRepository;
use App\User\UserService;
use PHPUnit\Framework\TestCase;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Session\SessionInterface;

final class UserServiceValidationTest extends TestCase
{
    public function testStatusMustBeZeroOrOne(): void
    {
        $this->expectException(ValidationException::class);
        $this->service()->setStatus(1, -1);
    }

    public function testAdministratorFlagMustBeZeroOrOne(): void
    {
        $this->expectException(ValidationException::class);
        $this->service()->setAdmin(1, 2);
    }

    private function service(): UserService
    {
        $repository = new UserRepository($this->createStub(ConnectionInterface::class));
        $auth = new AuthService($repository, $this->createStub(SessionInterface::class));

        return new UserService($repository, $auth);
    }
}
