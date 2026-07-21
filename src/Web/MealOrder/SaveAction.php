<?php

declare(strict_types=1);

namespace App\Web\MealOrder;

use App\MealOrder\OrderService;
use App\Shared\Exception\ForbiddenException;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\RequestInput;
use App\Web\Shared\CurrentUser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class SaveAction
{
    public function __construct(private OrderService $orders, private CurrentRoute $currentRoute) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RequestInput($request);
        /** @var list<int> $selectedItemIds */
        $selectedItemIds = array_values(array_map(static fn(mixed $value): int => is_numeric($value) ? (int) $value : 0, $input->array('selected_item_ids')));
        $currentUser = CurrentUser::fromRequest($request);
        $rawTarget = $input->mixed('target_user_id');
        $targetUserId = is_numeric($rawTarget) && (int) $rawTarget > 0 ? (int) $rawTarget : null;
        // 代他人点餐属管理操作，普通员工只能提交自己的订单。
        if ($targetUserId !== null && $targetUserId !== $currentUser->id && !$currentUser->isAdministrator()) {
            throw new ForbiddenException('仅管理员可为他人代点餐');
        }
        $order = $this->orders->save(
            $currentUser->id,
            (string) $this->currentRoute->getArgument('date'),
            (int) $this->currentRoute->getArgument('mealType'),
            $input->int('publication_id'),
            $selectedItemIds,
            $input->int('expected_revision', -1),
            $targetUserId,
        );

        return ApiResponse::success(['order' => $order], '点餐已保存');
    }
}
