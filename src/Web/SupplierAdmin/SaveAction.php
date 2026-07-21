<?php

declare(strict_types=1);

namespace App\Web\SupplierAdmin;

use App\MealMenu\SupplierService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class SaveAction
{
    public function __construct(private SupplierService $suppliers) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $id = $input->int('id');

        return ApiResponse::success(['supplier' => $this->suppliers->save(
            $id > 0 ? $id : null,
            $input->requiredString('name', '供应商名称'),
            $input->string('note'),
            CurrentUser::fromRequest($request)->id,
        )]);
    }
}
