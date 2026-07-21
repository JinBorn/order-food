<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;
use HttpSoft\Message\ServerRequest;

use function json_decode;
use function PHPUnit\Framework\assertSame;

use const JSON_THROW_ON_ERROR;

final class MealOrderAccessCest
{
    public function overviewRequiresLogin(FunctionalTester $tester): void
    {
        $this->assertUnauthorized($tester->sendRequest(new ServerRequest(uri: '/api/meal-ordering/overview')));
    }

    public function allOrdersRequireLogin(FunctionalTester $tester): void
    {
        $this->assertUnauthorized($tester->sendRequest(new ServerRequest(uri: '/api/meal-orders')));
    }

    private function assertUnauthorized(\Psr\Http\Message\ResponseInterface $response): void
    {
        /** @var array{code:int,message:string,data:array<string,mixed>} $payload */
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        assertSame(401, $response->getStatusCode());
        assertSame(401, $payload['code']);
        assertSame('请先登录', $payload['message']);
    }
}
