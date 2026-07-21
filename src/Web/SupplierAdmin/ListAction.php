<?php

declare(strict_types=1);

namespace App\Web\SupplierAdmin;

use App\MealMenu\SupplierService;
use App\Shared\Http\ApiResponse;
use Psr\Http\Message\ResponseInterface;

final readonly class ListAction
{
    public function __construct(private SupplierService $suppliers) {}

    public function __invoke(): ResponseInterface
    {
        return ApiResponse::success(['items' => $this->suppliers->list()]);
    }
}
