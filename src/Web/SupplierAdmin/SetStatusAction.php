<?php

declare(strict_types=1);

namespace App\Web\SupplierAdmin;

use App\MealMenu\SupplierService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class SetStatusAction
{
    public function __construct(private SupplierService $suppliers, private CurrentRoute $currentRoute) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);

        return ApiResponse::success(['supplier' => $this->suppliers->setStatus(
            (int) $this->currentRoute->getArgument('id'),
            $input->int('status'),
            CurrentUser::fromRequest($request)->id,
        )]);
    }
}
