<?php

declare(strict_types=1);

namespace App\Web\MenuQuery;

use App\MealMenu\MenuService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class PublishedAction
{
    public function __construct(private MenuService $menus) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $from = $input->queryString('from', date('Y-m-d'));
        $to = $input->queryString('to', $from);

        return ApiResponse::success(['items' => $this->menus->published($from, $to)]);
    }
}
