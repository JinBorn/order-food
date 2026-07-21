<?php

declare(strict_types=1);

namespace App\Web\MenuAdmin;

use App\MealMenu\MenuService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class SaveAction
{
    public function __construct(private MenuService $menus) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        $data = [
            'date' => $input->requiredString('date', '日期'),
            'meal_type' => $input->int('meal_type'),
            'supplier_id' => $input->int('supplier_id'),
            'rule_type' => $input->int('rule_type', 1),
            'choose_count' => $input->mixed('choose_count'),
            'meat_count' => $input->mixed('meat_count'),
            'veg_count' => $input->mixed('veg_count'),
            'deadline_override' => $input->string('deadline_override'),
            'draft_revision' => $input->mixed('draft_revision'),
            'items' => $input->array('items'),
        ];

        return ApiResponse::success(['menu' => $this->menus->saveDraft($data, CurrentUser::fromRequest($request)->id)]);
    }
}
