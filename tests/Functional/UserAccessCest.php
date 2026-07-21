<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;
use HttpSoft\Message\ServerRequest;

use function json_decode;
use function PHPUnit\Framework\assertSame;

use const JSON_THROW_ON_ERROR;

final class UserAccessCest
{
    public function adminListRequiresLogin(FunctionalTester $tester): void
    {
        $response = $tester->sendRequest(new ServerRequest(uri: '/api/users'));
        /** @var array{code: int, message: string, data: array<string, mixed>} $payload */
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        assertSame(401, $response->getStatusCode());
        assertSame(401, $payload['code']);
        assertSame('请先登录', $payload['message']);
    }

    public function profileRequiresLogin(FunctionalTester $tester): void
    {
        $response = $tester->sendRequest(new ServerRequest(uri: '/api/profile'));
        /** @var array{code: int, message: string, data: array<string, mixed>} $payload */
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        assertSame(401, $response->getStatusCode());
        assertSame(401, $payload['code']);
    }
}
