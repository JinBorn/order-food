<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;
use HttpSoft\Message\ServerRequest;

use function PHPUnit\Framework\assertGreaterThanOrEqual;

final class MenuAccessCest
{
    public function adminRoutesRequireLogin(FunctionalTester $tester): void
    {
        $uri = '/api/meal-suppliers';
        $response = $tester->sendRequest(new ServerRequest(uri: $uri));
        $this->assertUnauthorized($response);
    }

    public function menuWeekRequiresLogin(FunctionalTester $tester): void
    {
        $uri = '/api/meal-menus/week?start=2026-07-20';
        $response = $tester->sendRequest(new ServerRequest(uri: $uri));
        $this->assertUnauthorized($response);
    }

    public function publishedRequiresLogin(FunctionalTester $tester): void
    {
        $uri = '/api/meal-menus/published?from=2026-07-20';
        $response = $tester->sendRequest(new ServerRequest(uri: $uri));
        $this->assertUnauthorized($response);
    }

    private function assertUnauthorized(\Psr\Http\Message\ResponseInterface $response): void
    {
        assertGreaterThanOrEqual(400, $response->getStatusCode());
    }
}
